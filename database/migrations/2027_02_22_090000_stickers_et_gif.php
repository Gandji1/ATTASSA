<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Stickers et GIF : packs (gratuits ou payants), stickers créés par les membres, achats et favoris. Ajouts seulement. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sticker_packs', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60);
            $t->string('slug', 80)->unique();
            $t->unsignedInteger('price')->default(0);   // XOF ; 0 = gratuit
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });
        Schema::create('stickers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pack_id')->nullable()->constrained('sticker_packs')->cascadeOnDelete();
            $t->foreignId('owner_id')->nullable()->constrained('users')->cascadeOnDelete();
            $t->string('kind', 8)->default('sticker');   // sticker | gif
            $t->string('path');                          // « /… » : fourni avec le site ; sinon sur le disque média
            $t->string('label', 80)->nullable();
            $t->timestamps();
            $t->index('pack_id');
            $t->index('owner_id');
            $t->index('path');
        });
        Schema::create('sticker_pack_purchases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('pack_id')->constrained('sticker_packs')->cascadeOnDelete();
            $t->unsignedInteger('price');
            $t->string('reference', 40);
            $t->timestamps();
            $t->unique(['user_id', 'pack_id']);
        });
        Schema::create('sticker_favorites', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sticker_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['user_id', 'sticker_id']);
        });
        Schema::table('comments', fn (Blueprint $t) => $t->string('sticker_url')->nullable());

        $this->packsFournis();
    }

    /** Les dessins livrés avec le site (public/expressions) : deux packs offerts, deux payants, un pack de GIF. */
    private function packsFournis(): void
    {
        $packs = [
            ['tassa', 'Tassa', 0, 'sticker', ['salut' => 'Salut', 'merci' => 'Merci', 'ok' => 'OK', 'bravo' => 'Bravo', 'mdr' => 'MDR rire', 'adore' => 'J\'adore amour',
                'triste' => 'Triste', 'fache' => 'Fâché colère', 'surpris' => 'Surpris waouh', 'dodo' => 'Bonne nuit dodo', 'reflechit' => 'Je réfléchis', 'courage' => 'Courage']],
            ['mots', 'Mots d\'ici', 0, 'sticker', ['on-est-ensemble' => 'On est ensemble', 'yako' => 'Yako', 'cest-comment' => 'C\'est comment', 'merci-beaucoup' => 'Merci beaucoup',
                'bonjour' => 'Bonjour', 'jarrive' => 'J\'arrive', 'cest-bon' => 'C\'est bon', 'waouh' => 'Waouh', 'felicitations' => 'Félicitations', 'courage' => 'Force et courage']],
            ['fete', 'Fête', 100, 'sticker', ['anniversaire' => 'Joyeux anniversaire', 'cadeau' => 'Cadeau pour toi', 'champion' => 'Champion', 'feux' => 'Quelle fête',
                'ballons' => 'Joyeux', 'danse' => 'On danse']],
            ['amour', 'Amour', 100, 'sticker', ['coeur' => 'Cœur', 'bisou' => 'Bisou', 'je-taime' => 'Je t\'aime', 'tu-me-manques' => 'Tu me manques', 'une-rose' => 'Une rose', 'toi-et-moi' => 'Toi et moi']],
            ['gifs', 'GIF', 0, 'gif', ['bravo' => 'Bravo', 'merci' => 'Merci', 'mdr' => 'MDR rire', 'oui' => 'Oui', 'non' => 'Non', 'bonjour' => 'Bonjour', 'bonne-nuit' => 'Bonne nuit',
                'amour' => 'Je t\'aime', 'anniversaire' => 'Joyeux anniversaire', 'feu' => 'Trop fort', 'salut' => 'Coucou salut', 'triste' => 'Oh non triste']],
        ];
        $maintenant = now();
        foreach ($packs as $rang => [$slug, $nom, $prix, $genre, $dessins]) {
            $id = DB::table('sticker_packs')->insertGetId(['name' => $nom, 'slug' => $slug, 'price' => $prix, 'is_active' => true, 'sort' => $rang, 'created_at' => $maintenant, 'updated_at' => $maintenant]);
            DB::table('stickers')->insert(collect($dessins)->map(fn ($libelle, $fichier) => [
                'pack_id' => $id, 'kind' => $genre, 'label' => $libelle, 'created_at' => $maintenant, 'updated_at' => $maintenant,
                'path' => $genre === 'gif' ? "/expressions/gifs/{$fichier}.gif" : "/expressions/stickers/{$slug}/{$fichier}.svg",
            ])->values()->all());
        }
    }

    public function down(): void
    {
        Schema::table('comments', fn (Blueprint $t) => $t->dropColumn('sticker_url'));
        Schema::dropIfExists('sticker_favorites');
        Schema::dropIfExists('sticker_pack_purchases');
        Schema::dropIfExists('stickers');
        Schema::dropIfExists('sticker_packs');
    }
};
