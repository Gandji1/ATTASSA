<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdCampaign;
use App\Models\MarketplaceOrder;
use App\Models\PaymentTransaction;
use App\Models\PlatformRevenue;
use App\Models\PostBoost;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Comptabilité de la plateforme : tout ce qu'un membre dépense passe par le registre `platform_revenues`,
 * une écriture par paiement, qui dit ce qui a été payé, ce qui a été reversé et ce que la plateforme garde.
 * Cette page en donne la lecture comptable : produits, charges, trésorerie et engagements envers les membres.
 */
class ComptabiliteController extends Controller
{
    /** Périodes proposées, en jours (null = depuis le début). */
    private const PERIODES = [
        'jour'  => ['libelle' => "Aujourd'hui", 'jours' => 0],
        'semaine' => ['libelle' => '7 derniers jours', 'jours' => 7],
        'mois'  => ['libelle' => 'Ce mois', 'jours' => null],
        '90j'   => ['libelle' => '90 derniers jours', 'jours' => 90],
        'tout'  => ['libelle' => 'Depuis le début', 'jours' => null],
    ];

    public function index(Request $request)
    {
        $periode = array_key_exists((string) $request->query('periode'), self::PERIODES) ? (string) $request->query('periode') : 'mois';
        [$depuis, $libellePeriode] = $this->bornes($periode);

        $journal     = $this->journal($depuis)->paginate(40)->withQueryString();
        $engagements = $this->engagements();

        return view('admin.comptabilite.index', ['disponible' => $this->disponible($engagements)] + [
            'periode'        => $periode,
            'periodes'       => self::PERIODES,
            'libellePeriode' => $libellePeriode,
            'produits'       => $this->produits($depuis),
            'totaux'         => $this->totaux($depuis),
            'tresorerie'     => $this->tresorerie($depuis),
            'engagements'    => $engagements,
            'journal'        => $journal,
            'controle'       => $this->controle(),
        ]);
    }

    /** Export CSV du journal de la période, pour un comptable ou un tableur. */
    public function export(Request $request): StreamedResponse
    {
        $periode = array_key_exists((string) $request->query('periode'), self::PERIODES) ? (string) $request->query('periode') : 'mois';
        [$depuis] = $this->bornes($periode);
        $lignes = $this->journal($depuis);

        return response()->streamDownload(function () use ($lignes) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");                       // BOM : Excel lit les accents correctement
            fputcsv($out, ['Date', 'Catégorie', 'Référence', 'Payé par', 'Bénéficiaire', 'Payé (XOF)', 'Reversé (XOF)', 'Gardé par la plateforme (XOF)'], ';');
            $lignes->chunk(500, function ($paquet) use ($out) {
                foreach ($paquet as $l) {
                    fputcsv($out, [
                        $l->created_at?->format('d/m/Y H:i'),
                        PlatformRevenue::SOURCES[$l->source] ?? $l->source,
                        $l->reference,
                        $l->payer?->full_name ?? '—',
                        $l->payee?->full_name ?? '—',
                        number_format((float) $l->gross, 2, ',', ''),
                        number_format((float) $l->payee_amount, 2, ',', ''),
                        number_format((float) $l->commission, 2, ',', ''),
                    ], ';');
                }
            });
            fclose($out);
        }, 'comptabilite-'.$periode.'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0: ?\Illuminate\Support\Carbon, 1: string} */
    private function bornes(string $periode): array
    {
        return match ($periode) {
            'jour'    => [today(), "aujourd'hui"],
            'semaine' => [now()->subDays(7), 'sur 7 jours'],
            '90j'     => [now()->subDays(90), 'sur 90 jours'],
            'tout'    => [null, 'depuis le début'],
            default   => [now()->startOfMonth(), 'ce mois'],
        };
    }

    private function journal(?\Illuminate\Support\Carbon $depuis)
    {
        return PlatformRevenue::with('payer:id,first_name,last_name,username', 'payee:id,first_name,last_name,username')
            ->when($depuis, fn ($q) => $q->where('created_at', '>=', $depuis))
            ->latest('id');
    }

    /** Produits par catégorie : ce que les membres ont payé, ce qui leur a été reversé, ce qui reste à la plateforme. */
    private function produits(?\Illuminate\Support\Carbon $depuis)
    {
        return PlatformRevenue::selectRaw('source, COUNT(*) as operations, SUM(gross) as paye, SUM(payee_amount) as reverse, SUM(commission) as garde')
            ->when($depuis, fn ($q) => $q->where('created_at', '>=', $depuis))
            ->groupBy('source')->orderByDesc('garde')->get()
            ->map(function ($l) {
                $l->libelle = PlatformRevenue::SOURCES[$l->source] ?? $l->source;
                $l->depense = in_array($l->source, PlatformRevenue::DEPENSES, true);
                return $l;
            });
    }

    private function totaux(?\Illuminate\Support\Carbon $depuis): array
    {
        $base = fn () => PlatformRevenue::query()->when($depuis, fn ($q) => $q->where('created_at', '>=', $depuis));
        $recettes = (float) $base()->whereNotIn('source', PlatformRevenue::DEPENSES)->sum('commission');
        // Une charge est enregistrée en négatif (crédit offert, gains créateurs) : on la présente en valeur
        // absolue et on la RETRANCHE des recettes. Additionner les deux gonflerait le résultat.
        $charges = abs((float) $base()->whereIn('source', PlatformRevenue::DEPENSES)->sum('commission'));

        return [
            'paye_par_les_membres' => (float) $base()->whereNotIn('source', PlatformRevenue::DEPENSES)->sum('gross'),
            'reverse_aux_membres'  => (float) $base()->whereNotIn('source', PlatformRevenue::DEPENSES)->sum('payee_amount'),
            'recettes'             => $recettes,
            'charges'              => $charges,
            'resultat'             => round($recettes - $charges, 2),
            'ecritures'            => (int) $base()->count(),
        ];
    }

    /** Argent réellement entré et sorti de la plateforme par les passerelles de paiement. */
    private function tresorerie(?\Illuminate\Support\Carbon $depuis): array
    {
        $recharges = PaymentTransaction::where('status', 'succeeded')->when($depuis, fn ($q) => $q->where('created_at', '>=', $depuis));
        $retraits  = WithdrawalRequest::where('status', 'paid')->when($depuis, fn ($q) => $q->where('reviewed_at', '>=', $depuis));

        return [
            'recharges'       => (float) (clone $recharges)->sum('amount'),
            'recharges_n'     => (int) (clone $recharges)->count(),
            'par_passerelle'  => (clone $recharges)->selectRaw('provider, COUNT(*) as n, SUM(amount) as total')
                ->groupBy('provider')->orderByDesc('total')->get(),
            'retraits'        => (float) (clone $retraits)->sum('net_amount'),
            'retraits_frais'  => (float) (clone $retraits)->sum('fee'),
            'retraits_n'      => (int) (clone $retraits)->count(),
        ];
    }

    /**
     * Ce que la plateforme détient pour le compte des membres : ce n'est pas à elle.
     * Les budgets de boost n'en font PAS partie : ils sont encaissés dès le paiement (le boost démarre
     * aussitôt, sans validation). Le chiffre reste affiché à part, car un boost arrêté avant la fin rend
     * la part non diffusée, ce qui viendra alors en déduction des recettes.
     */
    private function engagements(): array
    {
        $boostsVivants = PostBoost::whereIn('status', PostBoost::LIVE);
        $campsVivantes = AdCampaign::whereIn('status', ['active', 'paused', 'pending_review']);

        return [
            'portefeuilles' => round((float) Wallet::sum('balance') - (float) Wallet::sum('dotation_balance'), 2),
            'dotation'      => (float) Wallet::sum('dotation_balance'),
            'sequestre'     => (float) MarketplaceOrder::whereIn('status', MarketplaceOrder::HELD)->sum('amount'),
            'budgets_pub'   => round(
                (float) (clone $boostsVivants)->selectRaw('COALESCE(SUM(GREATEST(budget_held - spent, 0)), 0) as t')->value('t')
                + (float) (clone $campsVivantes)->selectRaw('COALESCE(SUM(GREATEST(budget_held - total_spent, 0)), 0) as t')->value('t'), 2),
            'retraits_en_attente' => (float) WithdrawalRequest::whereIn('status', ['pending', 'processing'])->sum('amount'),
        ];
    }

    /** Somme réellement due aux membres : les budgets de boost encaissés n'en font pas partie. */
    private function dette(array $e): float
    {
        return round($e['portefeuilles'] + $e['dotation'] + $e['sequestre'] + $e['retraits_en_attente'], 2);
    }

    /**
     * La séparation demandée : d'un côté la caisse réelle (tout ce qui est entré par les passerelles depuis
     * le début, moins tout ce qui est sorti vers les comptes Mobile Money), de l'autre ce que la plateforme
     * doit encore aux membres. La différence est ce qui lui appartient vraiment et qu'elle peut dépenser.
     */
    private function disponible(array $engagements): array
    {
        $entre = (float) PaymentTransaction::where('status', 'succeeded')->sum('amount');
        $sorti = (float) WithdrawalRequest::where('status', 'paid')->sum('net_amount');
        $caisse = round($entre - $sorti, 2);
        $du     = $this->dette($engagements);

        return [
            'entre'   => $entre,
            'sorti'   => $sorti,
            'caisse'  => $caisse,
            'du'      => $du,
            'a_nous'  => round($caisse - $du, 2),
            'gains'   => round((float) PlatformRevenue::whereNotIn('source', PlatformRevenue::DEPENSES)->sum('commission')
                              - abs((float) PlatformRevenue::whereIn('source', PlatformRevenue::DEPENSES)->sum('commission')), 2),
        ];
    }

    /**
     * Contrôle de cohérence. Dans une écriture, ce que le membre a payé se répartit entre ce qui lui a été
     * rendu ou reversé à un bénéficiaire et ce que la plateforme garde ; le reste est encore détenu (budget de
     * boost pas encore consommé, vente en séquestre). Reverser ou garder PLUS que ce qui a été payé est en
     * revanche impossible : c'est un bogue, et c'est ce que ce contrôle cherche.
     */
    private function controle(): array
    {
        $fautives = fn () => PlatformRevenue::whereNotIn('source', PlatformRevenue::DEPENSES)
            ->whereRaw('payee_amount + commission > gross + 0.01');

        return [
            'ecarts'       => (int) $fautives()->count(),
            'exemples'     => $fautives()->latest('id')->limit(5)->get(),
            'en_attente'   => round((float) PlatformRevenue::whereNotIn('source', PlatformRevenue::DEPENSES)
                ->selectRaw('COALESCE(SUM(gross - payee_amount - commission), 0) as t')->value('t'), 2),
        ];
    }
}
