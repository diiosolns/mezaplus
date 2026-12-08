<?php

namespace Tests\Feature\Analytics;

use App\Models\Menu\MenuCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ADR-0021 §1: the two new portal events. A tap on a menu category sends the category's
 * public id (same-site only); an offer list records one impression per offer shown. Bots
 * record nothing.
 */
class PortalTrackingTest extends TestCase
{
    use BuildsAnalytics, RefreshDatabase;

    private function events(string $type): int
    {
        return DB::table('engagement_events')->where('event_type', $type)->count();
    }

    public function test_a_category_tap_is_counted_once_per_request_and_only_from_this_site(): void
    {
        $live = $this->livePortal('tr-category');
        $category = $this->inTenant($live['r']->tenant, fn () => MenuCategory::query()->where('name', 'Mains')->firstOrFail());
        $menu = $this->withHeaders($this->phone())->get(route('customer.menu', ['restaurant' => 'tr-category', 'menu' => $live['menu']->public_id]));
        $menu->assertOk()->assertSee('data-category-beacon=', false)->assertSee('#c-'.$category->public_id, false);
        $beacon = route('customer.beacon.category', ['restaurant' => 'tr-category']);

        $this->withHeaders($this->origin())->post($beacon, ['category' => $category->public_id])->assertNoContent();
        $this->assertSame(1, $this->events('category_view'));
        $this->assertSame('menu_category', DB::table('engagement_events')->where('event_type', 'category_view')->value('subject_type'));
        $this->assertSame($category->id, (int) DB::table('engagement_events')->where('event_type', 'category_view')->value('subject_id'));

        // Another site, an unknown or malformed category, or a bot: nothing recorded.
        $this->withHeaders(['Origin' => 'https://evil.example'] + $this->phone())->post($beacon, ['category' => $category->public_id])->assertForbidden();
        $this->withHeaders($this->origin())->post($beacon, ['category' => '01HZZZZZZZZZZZZZZZZZZZZZZZ'])->assertNoContent();
        $this->withHeaders($this->origin())->post($beacon, ['category' => '<script>'])->assertNoContent();
        $this->withHeaders(['Origin' => rtrim((string) config('app.url'), '/'), 'User-Agent' => 'Googlebot/2.1'])->post($beacon, ['category' => $category->public_id])->assertNoContent();
        $this->assertSame(1, $this->events('category_view'));

        // Another restaurant's category is unknown here.
        $other = $this->livePortal('tr-category-other');
        $foreign = $this->inTenant($other['r']->tenant, fn () => MenuCategory::query()->firstOrFail());
        $this->withHeaders($this->origin())->post($beacon, ['category' => $foreign->public_id])->assertNoContent();
        $this->assertSame(1, $this->events('category_view'));
    }

    public function test_the_offer_list_records_one_impression_per_offer_shown(): void
    {
        $r = $this->livePortal('tr-offers')['r'];
        $first = $this->published($r, ['name' => 'Lunch']);
        $second = $this->published($r, ['name' => 'Dinner', 'title' => 'Dinner for two']);

        $this->withHeaders($this->phone())->get(route('customer.offers', ['restaurant' => 'tr-offers']))->assertOk();

        $this->assertSame(2, $this->events('offer_impression'));
        $this->assertEqualsCanonicalizing([$first->id, $second->id],
            DB::table('engagement_events')->where('event_type', 'offer_impression')->pluck('subject_id')->map(fn ($id) => (int) $id)->all());
        // Opening one offer is a view, not an impression.
        $this->withHeaders($this->phone())->get(route('customer.offers.show', ['restaurant' => 'tr-offers', 'campaign' => $first->public_id]))->assertOk();
        $this->assertSame(2, $this->events('offer_impression'));
        $this->assertSame(1, $this->events('offer_view'));

        $this->withHeaders(['User-Agent' => 'Googlebot/2.1'])->get(route('customer.offers', ['restaurant' => 'tr-offers']))->assertOk();
        $this->assertSame(2, $this->events('offer_impression'));
    }
}
