<?php

use App\Support\Brand;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 60.1: What's new was empty. Three short notes about the back-office redesign (Sprints 55 to 58), saved as
 * drafts: HQ reads them in What's new (HQ) and publishes them with one click, or edits them first. Nothing is shown to
 * agencies until HQ publishes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return; // content, not structure: tests start with an empty What's new (the notes are tested on their own)
        }
        $this->addNotes();
    }

    public function addNotes(): void
    {
        $notes = [
            [
                'title' => 'A cleaner, faster back office',
                'body' => 'Every page now opens with the numbers that matter, filter tabs and one clear main action. New leads, the Inbox, Contacts, Inspections, Listings, Offers and the Pipeline all work the same way, so once you know one page you know them all. Everything also fits a phone.',
            ],
            [
                'title' => 'Your website link on the dashboard, and integrations in one place',
                'body' => 'The dashboard shows your website address with View website and Copy link. Portals, portal health, feeds, your CRM, partners and the API, and moving from your old system are now tabs on one page under Marketing → Portals and integrations.',
            ],
            [
                'title' => 'Shorter menus that open and close',
                'body' => 'The menu is grouped into Today, Sales, Marketing, Website, Team, Account and Help and learning. Each group shows how many things are waiting inside it, and opens when you need it. Ask '.Brand::name().' answers any question about your records or how to do something.',
            ],
        ];
        foreach ($notes as $note) {
            if (DB::table('releases')->where('title', $note['title'])->exists()) {
                continue;
            }
            DB::table('releases')->insert([...$note, 'audience' => 'pro', 'published_at' => null, 'show_on_site' => false, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('releases')->whereNull('published_at')->whereIn('title', [
            'A cleaner, faster back office',
            'Your website link on the dashboard, and integrations in one place',
            'Shorter menus that open and close',
        ])->delete();
    }
};
