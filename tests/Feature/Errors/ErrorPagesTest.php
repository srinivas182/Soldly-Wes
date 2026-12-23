<?php

namespace Tests\Feature\Errors;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Sprint 58.2 (owner, 23 Dec 2026): error pages in plain words, in the product's look, with a way back. */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_missing_page_says_so_plainly_and_offers_a_way_back(): void
    {
        $this->get('/no-such-page-anywhere')->assertNotFound()
            ->assertSee('We can&#039;t find that page', false)->assertSee('Go to the home page')->assertSee('Go back');
    }

    public function test_a_refused_page_shows_the_reason_without_shouting(): void
    {
        Route::get('/_test-403', fn () => abort(403, 'Only the principal or admin can do this.'));
        $this->get('/_test-403')->assertForbidden()->assertSee('You can&#039;t open this page', false)
            ->assertSee('Only the principal or admin can do this.')->assertDontSee('text-transform: uppercase');
    }
}
