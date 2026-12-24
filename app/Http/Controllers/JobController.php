<?php
namespace App\Http\Controllers;

use App\Models\Job;
use App\Models\JobApplication;
use App\Models\Page;
use App\Notifications\JobApplicationReceived;
use App\Notifications\JobApplicationStatusChanged;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class JobController extends Controller
{
    public const TYPES = [
        'full_time'  => 'Temps plein',
        'part_time'  => 'Temps partiel',
        'contract'   => 'Contrat',
        'freelance'  => 'Freelance',
        'internship' => 'Stage',
        'volunteer'  => 'Bénévolat',
    ];

    public const STATUTS = [
        'applied'     => 'Envoyée',
        'viewed'      => 'Vue',
        'shortlisted' => 'Présélectionné',
        'interview'   => 'Entretien',
        'rejected'    => 'Non retenue',
        'hired'       => 'Retenue',
    ];

    public const PERIODS = ['hour' => 'heure', 'day' => 'jour', 'month' => 'mois', 'year' => 'an'];

    /** Liste publique des offres ouvertes, avec recherche, filtres et tri. */
    public function index(Request $request)
    {
        if (! Auth::check()) return app(\App\Http\Controllers\VisiteurController::class)->jobs();
        $request->validate([
            'q' => 'nullable|string|max:100', 'type' => ['nullable', Rule::in(array_keys(self::TYPES))],
            'location' => 'nullable|string|max:100', 'category' => 'nullable|string|max:80',
            'salary_min' => 'nullable|numeric|min:0', 'sort' => 'nullable|in:recent,salary',
        ]);
        $me = Auth::user();
        $jobs = Job::open()->visibleTo($me)->with('page')
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($s) =>
                $s->whereLike('title', '%'.$request->q.'%')->orWhereLike('description', '%'.$request->q.'%')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->type))
            ->when($request->filled('category'), fn ($q) => $q->whereLike('category', '%'.$request->category.'%'))
            ->when($request->filled('location'), fn ($q) => $q->whereLike('location', '%'.$request->location.'%'))
            ->when($request->filled('salary_min'), fn ($q) => $q->where(fn ($s) => $s->where('salary_max', '>=', $request->salary_min)->orWhere('salary_min', '>=', $request->salary_min)))
            ->when($request->boolean('remote'), fn ($q) => $q->where('is_remote', true))
            ->when($request->input('sort') === 'salary', fn ($q) => $q->orderByRaw('salary_max is null')->orderByDesc('salary_max')->orderByDesc('id'), fn ($q) => $q->latest()->orderByDesc('id'))
            ->paginate(20);

        $applied = JobApplication::where('user_id', $me->id)->whereIn('job_id', $jobs->pluck('id'))->pluck('job_id')->all();
        return view('jobs.index', ['jobs' => $jobs, 'types' => self::TYPES, 'applied' => $applied]);
    }

    public function show(Job $job)
    {
        if (! Auth::check()) return app(\App\Http\Controllers\VisiteurController::class)->job($job);
        $me = Auth::user();
        $job->load('page', 'poster');
        $application = JobApplication::where('job_id', $job->id)->where('user_id', $me->id)->first();
        $manage = $job->canBeManagedBy($me);
        // Visible : offre ouverte d'une page publiée (hors blocage), ou équipe de la page, ou candidat déjà inscrit
        $visible = Job::visibleTo($me)->whereKey($job->id)->exists() && ($job->isOpen() || $application);
        abort_unless($visible || $manage, 404);

        return view('jobs.show', [
            'job' => $job, 'types' => self::TYPES, 'periods' => self::PERIODS, 'statuts' => self::STATUTS,
            'application' => $application, 'postule' => (bool) $application, 'manage' => $manage,
            'isOpen' => $job->isOpen(),
        ]);
    }

    /** Dépôt d'une candidature. */
    public function apply(Request $request, Job $job)
    {
        $me = Auth::user();
        abort_unless(Job::visibleTo($me)->whereKey($job->id)->exists(), 404);
        abort_unless($job->isOpen(), 422, 'Cette offre n\'accepte plus de candidatures.');
        abort_if($job->canBeManagedBy($me) || $job->user_id === $me->id, 422, 'Vous ne pouvez pas postuler à une offre de votre propre page.');

        $request->validate([
            'cover_letter' => 'nullable|string|max:3000',
            'cv'           => 'nullable|file|mimes:pdf,doc,docx|max:5120',
        ]);

        $candidature = DB::transaction(function () use ($request, $job, $me) {
            Job::whereKey($job->id)->lockForUpdate()->first();
            abort_if(JobApplication::where('job_id', $job->id)->where('user_id', $me->id)->exists(), 422, 'Vous avez déjà postulé à cette offre.');
            $c = JobApplication::create([
                'job_id'       => $job->id,
                'user_id'      => $me->id,
                'cover_letter' => $request->input('cover_letter'),
                'cv_path'      => $request->hasFile('cv') ? $request->file('cv')->store('cv', private_disk()) : null,
                'status'       => 'applied',
            ]);
            $job->increment('applications_count');
            return $c;
        });

        // Le recruteur (et le propriétaire de la page s'il est différent) sont prévenus
        collect([$job->poster, $job->page?->owner])->filter()->unique('id')->reject(fn ($u) => $u->id === $me->id)
            ->each(fn ($u) => $u->notify(new JobApplicationReceived($candidature)));

        return response()->json(['application_id' => $candidature->id], 201);
    }

    /** Le candidat retire sa candidature (impossible une fois « retenue »). */
    public function withdraw(JobApplication $application)
    {
        abort_unless($application->user_id === Auth::id(), 403);
        abort_if($application->status === 'hired', 422, 'Une candidature retenue ne peut plus être retirée.');
        DB::transaction(function () use ($application) {
            if ($application->cv_path) {
                foreach ([private_disk(), media_disk()] as $disk) Storage::disk($disk)->delete($application->cv_path);
            }
            $job = $application->job;
            $application->delete();
            $job->update(['applications_count' => $job->applications()->count()]);
        });
        return response()->json(['withdrawn' => true]);
    }

    /** Candidatures envoyées par l'utilisateur connecté. */
    public function applications()
    {
        $applications = JobApplication::where('user_id', Auth::id())
            ->whereHas('job')
            ->with('job.page')
            ->latest()
            ->paginate(20);

        return view('jobs.applications', ['applications' => $applications, 'statuts' => self::STATUTS]);
    }

    /** Pages où l'utilisateur peut publier des offres. */
    private function recruiterPages()
    {
        $me = Auth::user();
        return Page::where('is_banned', false)->where(fn ($w) => $w->where('user_id', $me->id)
            ->orWhereIn('id', \App\Models\PageAdmin::where('user_id', $me->id)->whereIn('role', ['admin', 'editor'])->select('page_id')))
            ->orderBy('name')->get();
    }

    /** Espace recruteur : offres publiées et candidatures reçues (équipes de pages incluses). */
    public function recruiter(Request $request)
    {
        $me = Auth::user();
        $jobs = Job::managedBy($me)->with('page')->withCount('applications')->latest()->paginate(20);

        $applications = JobApplication::whereIn('job_id', Job::managedBy($me)->select('id'))
            ->when($request->filled('job'), fn ($q) => $q->where('job_id', $request->job))
            ->when($request->filled('status') && isset(self::STATUTS[$request->status]), fn ($q) => $q->where('status', $request->status))
            ->with('applicant', 'job')
            ->latest()->limit(100)->get();

        return view('jobs.recruiter', [
            'jobs' => $jobs, 'applications' => $applications, 'pages' => $this->recruiterPages(),
            'types' => self::TYPES, 'statuts' => self::STATUTS,
            'filterJob' => $request->input('job'), 'filterStatus' => $request->input('status'),
        ]);
    }

    public function create(Request $request)
    {
        $pages = $this->recruiterPages();
        // Recruter passe par une page : on explique et on y conduit, au lieu d'une page d'erreur
        if ($pages->isEmpty()) {
            return redirect()->route('pages.create')
                ->with('error', "Pour publier une offre d'emploi, créez d'abord la page de votre entreprise ou de votre activité.");
        }
        return view('jobs.form', ['job' => null, 'pages' => $pages, 'types' => self::TYPES, 'periods' => self::PERIODS, 'pageId' => (int) $request->input('page')]);
    }

    public function edit(Job $job)
    {
        abort_unless($job->canBeManagedBy(Auth::user()), 403);
        return view('jobs.form', ['job' => $job, 'pages' => collect([$job->page]), 'types' => self::TYPES, 'periods' => self::PERIODS, 'pageId' => $job->page_id]);
    }

    private function rules(bool $creating): array
    {
        return [
            'page_id'         => [$creating ? 'required' : 'prohibited', 'integer', 'exists:pages,id'],
            'title'           => 'required|string|max:255',
            'description'     => 'required|string|max:10000',
            'category'        => 'nullable|string|max:80',
            'location'        => 'nullable|string|max:255',
            'is_remote'       => 'sometimes|boolean',
            'type'            => ['required', Rule::in(array_keys(self::TYPES))],
            'salary_min'      => 'nullable|numeric|min:0|max:999999999',
            'salary_max'      => 'nullable|numeric|min:0|max:999999999',
            'salary_period'   => ['nullable', Rule::in(array_keys(self::PERIODS))],
            'requirements'    => 'nullable|string|max:3000',
            'benefits'        => 'nullable|string|max:3000',
            'expires_at'      => 'nullable|date|after:today',
        ];
    }

    /** Une ligne = un élément ; on stocke un tableau JSON. */
    private function lines(?string $text): ?array
    {
        $rows = collect(preg_split('/\R/', (string) $text))->map(fn ($l) => trim($l, " \t-•*"))->filter()->take(30)->values()->all();
        return $rows ?: null;
    }

    private function payload(Request $request, array $data): array
    {
        if (isset($data['salary_min'], $data['salary_max']) && (float) $data['salary_max'] < (float) $data['salary_min']) {
            throw ValidationException::withMessages(['salary_max' => 'Le salaire maximum doit être supérieur ou égal au minimum.']);
        }
        $data['requirements'] = $this->lines($data['requirements'] ?? null);
        $data['benefits'] = $this->lines($data['benefits'] ?? null);
        $data['is_remote'] = $request->boolean('is_remote');
        $data['salary_period'] = $data['salary_period'] ?? 'month';
        return $data;
    }

    /** Publication d'une offre au nom d'une page dont on est propriétaire, administrateur ou éditeur. */
    public function store(Request $request)
    {
        $data = $this->payload($request, $request->validate($this->rules(true)));
        $page = Page::findOrFail($data['page_id']);
        abort_unless($page->userCan(Auth::id(), 'publish'), 403, 'Vous ne pouvez pas publier d\'offre pour cette page.');
        abort_if($page->is_banned || !$page->is_published, 422, 'Cette page n\'est pas publiée.');

        $job = Job::create([...$data, 'page_id' => $page->id, 'user_id' => Auth::id(), 'is_active' => true]);
        app(\App\Services\FeedAnnouncementService::class)->publishSafely($job);
        return response()->json(['job_id' => $job->id], 201);
    }

    public function update(Request $request, Job $job)
    {
        abort_unless($job->canBeManagedBy(Auth::user()), 403);
        $data = $this->payload($request, $request->validate($this->rules(false)));
        $job->update($data);
        return response()->json(['job_id' => $job->id]);
    }

    /** Le recruteur fait évoluer le statut d'une candidature et peut y joindre une note interne. */
    public function updateApplication(Request $request, JobApplication $application)
    {
        $application->loadMissing('job.page');
        abort_unless($application->job->canBeManagedBy(Auth::user()), 403);
        $data = $request->validate([
            'status'         => ['sometimes', Rule::in(array_keys(self::STATUTS))],
            'recruiter_note' => 'sometimes|nullable|string|max:2000',
        ]);

        $changed = false;
        if (isset($data['status']) && $data['status'] !== $application->status) {
            // « Vue » est un marqueur automatique : il ne fait jamais reculer une candidature déjà avancée
            if (!($data['status'] === 'viewed' && $application->status !== 'applied')) {
                $application->status = $data['status'];
                $application->status_changed_at = now();
                $changed = true;
            }
        }
        if (array_key_exists('recruiter_note', $data)) $application->recruiter_note = $data['recruiter_note'];
        $application->save();

        if ($changed) {
            $application->applicant?->notify(new JobApplicationStatusChanged($application));
        }
        return response()->json(['status' => $application->status]);
    }

    /**
     * Téléchargement du CV d'une candidature : réservé au candidat et aux recruteurs de la page.
     * Les CV d'avant la mise en place du disque privé restent lisibles depuis l'ancien disque média.
     */
    public function cv(JobApplication $application)
    {
        $application->loadMissing('job.page');
        $me = Auth::user();
        $recruiter = $application->job->canBeManagedBy($me);
        abort_unless($application->user_id === $me->id || $recruiter, 403);
        abort_unless($application->cv_path, 404);

        $disque = Storage::disk(private_disk())->exists($application->cv_path)
            ? Storage::disk(private_disk())
            : Storage::disk(media_disk());
        abort_unless($disque->exists($application->cv_path), 404);

        // Consulter le CV marque la candidature comme vue
        if ($recruiter && $application->status === 'applied') {
            $application->update(['status' => 'viewed', 'status_changed_at' => now()]);
            $application->applicant?->notify(new JobApplicationStatusChanged($application));
        }

        $extension = pathinfo($application->cv_path, PATHINFO_EXTENSION);
        return $disque->download($application->cv_path, 'CV-candidature-'.$application->id.'.'.$extension);
    }

    public function close(Job $job)
    {
        abort_unless($job->canBeManagedBy(Auth::user()), 403);
        $job->update(['is_active' => false]);
        return response()->json(['closed' => true]);
    }

    public function reopen(Request $request, Job $job)
    {
        abort_unless($job->canBeManagedBy(Auth::user()), 403);
        $data = $request->validate(['expires_at' => 'nullable|date|after:today']);
        $expiry = $data['expires_at'] ?? $job->expires_at;
        abort_if($expiry && \Illuminate\Support\Carbon::parse($expiry)->isPast(), 422, 'Indiquez une nouvelle date d\'expiration pour rouvrir cette offre.');
        $job->update(['is_active' => true, 'expires_at' => $expiry]);
        return response()->json(['reopened' => true]);
    }

    public function destroy(Job $job)
    {
        abort_unless($job->canBeManagedBy(Auth::user()), 403);
        $job->delete();
        return response()->json(['deleted' => true]);
    }
}
