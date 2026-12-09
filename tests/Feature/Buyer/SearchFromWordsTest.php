<?php

namespace Tests\Feature\Buyer;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\FakeAiClient;
use App\Domain\Ai\NoAiClient;
use App\Domain\Geo\Models\Suburb;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchFromWordsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_buyers_words_become_criteria_to_check_with_real_suburbs_only(): void
    {
        $manly = Suburb::factory()->create(['name' => 'Manly', 'postcode' => '2095', 'state' => 'NSW']);
        Suburb::factory()->create(['name' => 'Manly', 'postcode' => '4179', 'state' => 'QLD']);
        $this->app->instance(AiClient::class, (new FakeAiClient)->push((string) json_encode([
            'suburbs' => ['Manly NSW', 'Atlantis'], 'property_types' => ['house', 'castle'], 'min_price' => null, 'max_price' => 2500000,
            'min_bedrooms' => 3, 'features' => ['swimming_pool', 'helipad'], 'keywords' => 'beach',
        ])));

        $this->actingAs(User::factory()->create())->postJson('/buyer/alerts/understand', ['words' => '3 bed house near the beach in Manly NSW, under $2.5m, with a pool'])
            ->assertOk()
            ->assertJsonPath('criteria.suburbs', [['id' => $manly->id, 'label' => $manly->label()]])
            ->assertJsonPath('criteria.property_types', ['house'])
            ->assertJsonPath('criteria.max_price', 2500000)
            ->assertJsonPath('criteria.min_bedrooms', 3)
            ->assertJsonPath('criteria.features', ['swimming_pool'])
            ->assertJsonPath('criteria.keywords', 'beach');
    }

    public function test_without_ai_the_helper_is_not_offered(): void
    {
        $this->app->instance(AiClient::class, new NoAiClient);
        $user = User::factory()->create();

        $this->actingAs($user)->get('/buyer/alerts')->assertInertia(fn ($page) => $page->where('ai', false));
        $this->postJson('/buyer/alerts/understand', ['words' => 'a house'])->assertStatus(503);
    }
}
