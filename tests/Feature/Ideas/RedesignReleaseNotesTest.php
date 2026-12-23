<?php

namespace Tests\Feature\Ideas;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Sprint 60.1: three What's new notes about the redesign, saved as drafts for HQ to publish. */
class RedesignReleaseNotesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_notes_are_drafts_added_once(): void
    {
        $migration = require database_path('migrations/2027_06_04_000100_add_draft_release_notes_for_the_redesign.php');
        $migration->addNotes();
        $migration->addNotes();

        $this->assertSame(3, DB::table('releases')->count());
        $this->assertSame(0, DB::table('releases')->whereNotNull('published_at')->count());
        $this->assertSame(['pro'], DB::table('releases')->distinct()->pluck('audience')->all());

        $migration->down();
        $this->assertSame(0, DB::table('releases')->count());
    }
}
