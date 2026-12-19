<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Déménage la base PostgreSQL d'un serveur à un autre (Neon → PostgreSQL du serveur Coolify) :
 * copie TOUTES les tables de `move_source` (SOURCE_DB_*) vers `move_target` (TARGET_DB_*), schéma compris
 * (migrations rejouées sur la cible), puis vérifie ligne par ligne les totaux et recale les séquences.
 *
 *   --mode=rehearsal  répétition : copie, vérifie, ne verrouille rien ; répétable tant que la bascule n'a pas eu lieu
 *   --mode=final      copie définitive : écrit un marqueur dans la cible ; plus aucune copie ne pourra l'écraser
 *
 * La source n'est jamais modifiée (lecture seule) : Neon reste intact comme filet de sécurité.
 */
class MoveDatabase extends Command
{
    protected $signature = 'db:move {--mode=rehearsal : rehearsal|final} {--chunk=500}';
    protected $description = 'Copie la base (SOURCE_DB_* vers TARGET_DB_*) avec vérification des totaux';

    private const MARKER = '_db_move_done';

    public function handle(): int
    {
        $mode = $this->option('mode');
        if (! in_array($mode, ['rehearsal', 'final'], true)) { $this->error('mode : rehearsal ou final'); return self::FAILURE; }
        foreach (['SOURCE_DB_HOST', 'SOURCE_DB_DATABASE', 'SOURCE_DB_USERNAME', 'TARGET_DB_HOST', 'TARGET_DB_DATABASE', 'TARGET_DB_USERNAME'] as $k) {
            if (! env($k)) { $this->error("Variable manquante : {$k}"); return self::FAILURE; }
        }
        $src = DB::connection('move_source');
        $dst = DB::connection('move_target');
        $t0 = microtime(true);

        try {
            $this->line('source : '.$src->selectOne('select current_database() d, version() v')->v);
            $this->line('cible  : '.$dst->selectOne('select current_database() d, version() v')->v);
        } catch (\Throwable $e) { $this->error('Connexion impossible : '.$e->getMessage()); return self::FAILURE; }

        // Garde-fou : une fois la copie définitive faite, plus aucune copie ne peut écraser la cible.
        $done = $dst->selectOne("select to_regclass('public.".self::MARKER."') as t")->t;
        if ($done) {
            $this->info('Copie définitive déjà effectuée : rien à faire (la cible contient les données les plus récentes).');
            return self::SUCCESS;
        }

        // Le schéma de la cible = celui de l'application (mêmes migrations que la source).
        $this->line('migrations de la cible…');
        $code = Artisan::call('migrate', ['--database' => 'move_target', '--force' => true, '--no-interaction' => true]);
        if ($code !== 0) { $this->error('Migrations de la cible en échec : '.Artisan::output()); return self::FAILURE; }

        $tables = collect($src->select("select tablename from pg_tables where schemaname='public' order by tablename"))->pluck('tablename')->all();
        $tables = array_values(array_filter($tables, fn ($t) => $t !== self::MARKER));
        $dstTables = collect($dst->select("select tablename from pg_tables where schemaname='public'"))->pluck('tablename')->all();
        $missing = array_diff($tables, $dstTables);
        if ($missing) { $this->error('Tables absentes de la cible : '.implode(', ', $missing)); return self::FAILURE; }

        // Les contraintes de clés étrangères sont suspendues pendant la copie (réservé au super-utilisateur).
        try {
            $dst->statement("set session_replication_role = 'replica'");
        } catch (\Throwable $e) { $this->error('Impossible de suspendre les contraintes (super-utilisateur requis) : '.$e->getMessage()); return self::FAILURE; }

        $chunk = max(50, (int) $this->option('chunk'));
        try {
            $dst->beginTransaction();
            $dst->statement("set session_replication_role = 'replica'");
            $dst->statement('truncate table '.implode(', ', array_map(fn ($t) => '"'.$t.'"', $tables)).' restart identity cascade');

            foreach ($tables as $t) {
                $cols = collect($dst->select("select column_name, data_type from information_schema.columns where table_schema='public' and table_name=? order by ordinal_position", [$t]));
                $names = $cols->pluck('column_name')->all();
                if (! $names) continue;
                $srcCols = collect($src->select("select column_name from information_schema.columns where table_schema='public' and table_name=?", [$t]))->pluck('column_name')->all();
                $common = array_values(array_intersect($names, $srcCols));
                $list = implode(', ', array_map(fn ($c) => '"'.$c.'"', $common));
                $binary = $cols->filter(fn ($c) => $c->data_type === 'bytea')->pluck('column_name')->all();
                $n = 0;
                $batch = [];
                // Curseur côté client : les lignes sont lues une à une (pas de table entière en mémoire).
                foreach ($src->cursor("select {$list} from \"{$t}\"") as $row) {
                    $row = (array) $row;
                    foreach ($binary as $b) {
                        if (isset($row[$b]) && is_resource($row[$b])) $row[$b] = stream_get_contents($row[$b]);
                    }
                    $batch[] = $row;
                    if (count($batch) >= $chunk) { $this->insertBatch($dst, $t, $batch, $binary); $n += count($batch); $batch = []; }
                }
                if ($batch) { $this->insertBatch($dst, $t, $batch, $binary); $n += count($batch); }
                $this->line(sprintf('  %-44s %6d ligne(s)', $t, $n));
            }

            // Vérification : les totaux doivent être identiques table par table AVANT de valider.
            $bad = [];
            foreach ($tables as $t) {
                $a = (int) $src->selectOne("select count(*) c from \"{$t}\"")->c;
                $b = (int) $dst->selectOne("select count(*) c from \"{$t}\"")->c;
                if ($a !== $b) $bad[] = "{$t}: source {$a} ≠ cible {$b}";
            }
            if ($bad) throw new \RuntimeException('Totaux différents : '.implode(' | ', $bad));

            // Séquences : la prochaine insertion doit continuer après le dernier identifiant copié.
            $seqs = $dst->select("select s.relname as seq, t.relname as tbl, a.attname as col
                from pg_class s join pg_depend d on d.objid = s.oid and d.deptype in ('a','i')
                join pg_class t on t.oid = d.refobjid join pg_attribute a on a.attrelid = t.oid and a.attnum = d.refobjsubid
                join pg_namespace n on n.oid = s.relnamespace where s.relkind = 'S' and n.nspname = 'public'");
            foreach ($seqs as $q) {
                $dst->statement("select setval(pg_get_serial_sequence('\"{$q->tbl}\"', '{$q->col}'), greatest(coalesce((select max(\"{$q->col}\") from \"{$q->tbl}\"), 0), 1), (select count(*) > 0 from \"{$q->tbl}\"))");
            }

            if ($mode === 'final') {
                $dst->statement('create table '.self::MARKER.' (done_at timestamptz not null default now(), source_host text)');
                $dst->insert('insert into '.self::MARKER.' (source_host) values (?)', [(string) env('SOURCE_DB_HOST')]);
            }
            $dst->commit();
        } catch (\Throwable $e) {
            try { $dst->rollBack(); } catch (\Throwable) {}
            $this->error('ÉCHEC, rien n\'a été validé dans la cible : '.$e->getMessage());
            return self::FAILURE;
        }

        $this->info(sprintf('OK (%s) : %d tables copiées et vérifiées en %.1f s.', $mode, count($tables), microtime(true) - $t0));
        return self::SUCCESS;
    }

    private function insertBatch($dst, string $table, array $rows, array $binary): void
    {
        $cols = array_keys($rows[0]);
        $list = implode(', ', array_map(fn ($c) => '"'.$c.'"', $cols));
        $one = '('.implode(', ', array_fill(0, count($cols), '?')).')';
        // PostgreSQL limite à 65 535 paramètres par requête : on découpe en conséquence.
        $per = max(1, intdiv(60000, count($cols)));
        foreach (array_chunk($rows, $per) as $part) {
            $bind = [];
            foreach ($part as $r) foreach ($cols as $c) {
                $v = $r[$c];
                $bind[] = is_bool($v) ? ($v ? 'true' : 'false') : $v;
            }
            $dst->insert("insert into \"{$table}\" ({$list}) values ".implode(', ', array_fill(0, count($part), $one)), $bind);
        }
    }
}
