<?php
// Contrôleur reconstruit (l'original était corrompu dans l'archive livrée).
namespace App\Http\Controllers;

use App\Models\Job;
use App\Models\JobApplication;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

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

    /** Liste publique des offres, avec recherche et filtres. */
    public function index(Request $request)
    {
        $jobs = Job::with('page')
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($s) =>
                $s->whereLike('title', '%'.$request->q.'%')
                  ->orWhereLike('description', '%'.$request->q.'%')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->type))
            ->when($request->filled('location'), fn ($q) => $q->whereLike('location', '%'.$request->location.'%'))
            ->when($request->boolean('remote'), fn ($q) => $q->where('is_remote', true))
            ->latest()
            ->paginate(20);

        return view('jobs.index', ['jobs' => $jobs, 'types' => self::TYPES]);
    }

    public function show(Job $job)
    {
        return view('jobs.show', [
            'job'      => $job->load('page', 'poster'),
            'types'    => self::TYPES,
            'postule'  => JobApplication::where('job_id', $job->id)->where('user_id', Auth::id())->exists(),
        ]);
    }

    /** Dépôt d'une candidature. */
    public function apply(Request $request, Job $job)
    {
        abort_unless($job->is_active, 403, 'Cette offre n\'accepte plus de candidatures.');
        abort_if($job->user_id === Auth::id(), 400, 'Vous ne pouvez pas postuler à votre propre offre.');

        $request->validate([
            'cover_letter' => 'nullable|string|max:3000',
            'cv'           => 'nullable|file|mimes:pdf,doc,docx|max:5120',
        ]);

        $deja = JobApplication::where('job_id', $job->id)->where('user_id', Auth::id())->exists();
        abort_if($deja, 400, 'Vous avez déjà postulé à cette offre.');

        $candidature = JobApplication::create([
            'job_id'       => $job->id,
            'user_id'      => Auth::id(),
            'cover_letter' => $request->input('cover_letter'),
            'cv_path'      => $request->hasFile('cv') ? $request->file('cv')->store('cv', private_disk()) : null,
            'status'       => 'applied',
        ]);
        $job->increment('applications_count');

        return response()->json(['application_id' => $candidature->id], 201);
    }

    /** Candidatures envoyées par l'utilisateur connecté. */
    public function applications()
    {
        $applications = JobApplication::where('user_id', Auth::id())
            ->with('job.page')
            ->latest()
            ->paginate(20);

        return view('jobs.applications', ['applications' => $applications, 'statuts' => self::STATUTS]);
    }

    /** Espace recruteur : offres publiées et candidatures reçues. */
    public function recruiter()
    {
        $jobs = Job::where('user_id', Auth::id())
            ->with('page')
            ->withCount('applications')
            ->latest()
            ->paginate(20);

        $applications = JobApplication::whereIn('job_id', Job::where('user_id', Auth::id())->select('id'))
            ->with('applicant', 'job')
            ->latest()
            ->limit(30)
            ->get();

        return view('jobs.recruiter', [
            'jobs'         => $jobs,
            'applications' => $applications,
            'pages'        => Auth::user()->pages()->get(),
            'types'        => self::TYPES,
            'statuts'      => self::STATUTS,
        ]);
    }

    /** Publication d'une offre (rattachée à une page que l'on administre). */
    public function store(Request $request)
    {
        $data = $request->validate([
            'page_id'     => 'required|exists:pages,id',
            'title'       => 'required|string|max:255',
            'description' => 'required|string|max:10000',
            'category'    => 'nullable|string|max:80',
            'location'    => 'nullable|string|max:255',
            'is_remote'   => 'boolean',
            'type'        => 'required|in:'.implode(',', array_keys(self::TYPES)),
            'salary_min'  => 'nullable|numeric|min:0',
            'salary_max'  => 'nullable|numeric|min:0|gte:salary_min',
            'expires_at'  => 'nullable|date|after:today',
        ]);

        $page = Auth::user()->pages()->findOrFail($data['page_id']);

        $job = Job::create([...$data, 'page_id' => $page->id, 'user_id' => Auth::id(), 'is_active' => true]);

        return response()->json(['job_id' => $job->id], 201);
    }

    /** Le recruteur fait évoluer le statut d'une candidature. */
    public function updateApplication(Request $request, JobApplication $application)
    {
        abort_unless($application->job->user_id === Auth::id(), 403);
        $request->validate(['status' => 'required|in:'.implode(',', array_keys(self::STATUTS))]);

        $application->update(['status' => $request->status]);
        $application->applicant?->notify(new \App\Notifications\JobApplicationStatusChanged($application));

        return response()->json(['status' => $application->status]);
    }

    /**
     * Téléchargement du CV d'une candidature : réservé au candidat et au recruteur.
     * Les CV d'avant la mise en place du disque privé restent lisibles depuis l'ancien disque média.
     */
    public function cv(JobApplication $application)
    {
        $application->loadMissing('job');
        abort_unless(
            $application->user_id === Auth::id() || $application->job->user_id === Auth::id(),
            403
        );
        abort_unless($application->cv_path, 404);

        $disque = Storage::disk(private_disk())->exists($application->cv_path)
            ? Storage::disk(private_disk())
            : Storage::disk(media_disk());
        abort_unless($disque->exists($application->cv_path), 404);

        $extension = pathinfo($application->cv_path, PATHINFO_EXTENSION);
        return $disque->download($application->cv_path, 'CV-candidature-'.$application->id.'.'.$extension);
    }

    public function close(Job $job)
    {
        abort_unless($job->user_id === Auth::id(), 403);
        $job->update(['is_active' => false]);
        return response()->json(['closed' => true]);
    }
}
