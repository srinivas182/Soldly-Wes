<?php

namespace App\Http\Controllers\Projects;

use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Enums\EnquiryStatus;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Inbox\Inbox;
use App\Domain\Marketing\Seo\Seo;
use App\Domain\Network\Projects\Models\Lot;
use App\Domain\Network\Projects\Models\Project;
use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Storefront\Notifications\StorefrontEnquiryReceived;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** A project's public page on the network's storefront (Sprint 18.4): available lots and an enquiry form. */
class ProjectPageController extends Controller
{
    public function __construct(private readonly CurrentStorefront $current) {}

    public static function routes(): void
    {
        Route::get('projects/{slug}', [self::class, 'show'])->where('slug', '[a-z0-9-]+')->name('project-page.show');
        Route::post('projects/{slug}/enquire', [self::class, 'enquire'])->where('slug', '[a-z0-9-]+')->middleware('throttle:public-forms')->name('project-page.enquire');
    }

    public function show(Seo $seo, string $slug): Response
    {
        $project = $this->project($slug);
        $seo->set(['title' => $project->name.', '.$project->suburb_name, 'description' => Str::limit(Str::squish($project->description ?? (Project::KINDS[$project->kind].' in '.$project->suburb_name.' '.$project->state)), 160),
            'indexable' => true, 'canonical' => $project->path()]);

        return Inertia::render('storefront/project', [
            'project' => ['slug' => $project->slug, 'name' => $project->name, 'developer' => $project->developer_name, 'kind' => Project::KINDS[$project->kind] ?? $project->kind,
                'suburb' => $project->suburb_name, 'state' => $project->state, 'description' => $project->description, 'completion_date' => $project->completion_date?->toDateString(), 'hero_url' => $project->heroUrl()],
            'lots' => $project->lots()->with(['stage', 'project'])->where('status', 'available')->get()->map(fn (Lot $l) => $l->toRow())->values(),
        ]);
    }

    public function enquire(Request $request, string $slug): RedirectResponse
    {
        $project = $this->project($slug);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:190'], 'phone' => ['nullable', 'string', 'max:32'],
            'message' => ['required', 'string', 'max:2000'], 'website' => ['nullable', 'max:0']]);
        $enquiry = Enquiry::acrossAgencies()->create(['agency_id' => $project->agency_id, 'source' => EnquirySource::Storefront, 'status' => EnquiryStatus::New, 'name' => $data['name'],
            'email' => $data['email'], 'phone' => $data['phone'] ?? null, 'message' => 'About '.$project->name.': '.$data['message'], 'meta' => ['page' => 'project', 'project' => $project->id], 'received_at' => now()]);
        app(Inbox::class)->fromEnquiry($enquiry, null);
        Notification::send($project->agency->principals(), new StorefrontEnquiryReceived($enquiry, $project->name));

        return back()->with('status', 'Thanks, your message has been sent. An agent will be in touch.');
    }

    private function project(string $slug): Project
    {
        $storefront = $this->current->get();
        abort_if($storefront === null || $storefront->agency_id === null, 404);

        return Project::query()->with('agency')->where('agency_id', $storefront->agency_id)->where('slug', $slug)->where('status', 'selling')->firstOrFail();
    }
}
