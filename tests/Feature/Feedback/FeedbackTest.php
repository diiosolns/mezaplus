<?php

namespace Tests\Feature\Feedback;

use App\Exceptions\Feedback\FeedbackRejected;
use App\Jobs\Feedback\ApplyFeedbackRetentionJob;
use App\Models\Audit\ActivityLog;
use App\Models\Feedback\CustomerFeedback;
use App\Models\Feedback\FeedbackResponse;
use App\Models\Feedback\ReviewLink;
use App\Models\Notification\NotificationLog;
use App\Notifications\Operations\OperationalMail;
use App\Services\Customer\CustomerPrivacyService;
use App\Services\Feedback\FeedbackService;
use App\Services\Feedback\ReviewLinkService;
use App\Support\Analytics\MetricCatalog as M;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Analytics\BuildsAnalytics;
use Tests\TestCase;

/**
 * ADR-0021 §9–12, §21: feedback on the portal is private to the restaurant, safe to submit
 * (signed token, same site, rate limited, one per day), never tied to a reward, and the
 * review links are shown to everyone. Staff replies are permission- and branch-scoped and
 * audited; the e-mail goes out only when the customer asked for it.
 */
class FeedbackTest extends TestCase
{
    use BuildsAnalytics, RefreshDatabase;

    private function feedbackPage(string $slug, array $cookies = [], array $query = [])
    {
        return $this->withHeaders($this->phone())->withBrowser($cookies)->get(route('customer.feedback', ['restaurant' => $slug] + $query));
    }

    /** Opens the form and posts it like a browser; returns the response. */
    private function submit(string $slug, array $data, array $cookies = [], array $headers = [])
    {
        $page = $this->feedbackPage($slug, $cookies);
        $page->assertOk();
        [$token, $nonce] = $this->formFrom($page, '/feedback');
        $cookies[config('customers.form_cookie')] = $nonce;

        return $this->withHeaders($headers + $this->origin())->withBrowser($cookies)
            ->post(route('customer.feedback.store', ['restaurant' => $slug]), ['form_token' => $token] + $data);
    }

    private function link($r, string $provider, string $url): ReviewLink
    {
        $link = $this->inTenant($r->tenant, fn () => app(ReviewLinkService::class)->save(null, ['provider' => $provider, 'url' => $url], $r->owner));
        app()->forgetScopedInstances();

        return $link;
    }

    private function only($r): CustomerFeedback
    {
        return CustomerFeedback::acrossTenants()->where('tenant_id', $r->tenant->id)->sole();
    }

    public function test_a_guest_leaves_feedback_and_sees_the_review_links_whatever_the_rating(): void
    {
        $r = $this->livePortal('fb-guest')['r'];
        $this->link($r, 'google', 'https://g.page/r/mama-portal/review');
        $this->enableEmail();

        $page = $this->feedbackPage('fb-guest')->assertOk()->assertSee('How was your visit?')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        // Browsers send "Origin: null" with a page's own form posts under no-referrer, which the Origin check refuses.
        $this->assertSame('same-origin', $page->headers->get('Referrer-Policy'));

        $response = $this->submit('fb-guest', ['rating' => '1', 'comment' => "  Cold food\r\nand slow  "]);
        $response->assertStatus(303);
        $this->assertStringContainsString('/r/fb-guest/feedback/thanks', (string) $response->headers->get('Location'));

        $feedback = $this->only($r);
        $this->assertSame(1, $feedback->rating);
        $this->assertSame("Cold food\nand slow", $feedback->comment);
        $this->assertNull($feedback->customer_id);
        $this->assertFalse((bool) $feedback->wants_reply);
        $this->assertSame('new', $feedback->status->value);

        // A one-star rating still sees the review link: no review gating, and no reward.
        $thanks = $this->withHeaders($this->phone())->withBrowser([])->get((string) $response->headers->get('Location'));
        $thanks->assertOk()->assertSee('https://g.page/r/mama-portal/review', false)->assertSee('Thank you')
            ->assertDontSee('voucher')->assertDontSee('points');

        // The owner (who may reply) is told by e-mail, after commit.
        Notification::assertSentOnDemand(OperationalMail::class);
        $this->assertSame(1, NotificationLog::query()->where('tenant_id', $r->tenant->id)->where('status', 'sent')->count());
    }

    public function test_the_form_is_protected_validated_and_rate_limited(): void
    {
        $r = $this->livePortal('fb-guard')['r'];

        // No token, foreign origin, bad rating, overlong comment, unknown branch.
        $this->withHeaders($this->origin())->withBrowser([])->post(route('customer.feedback.store', ['restaurant' => 'fb-guard']), ['rating' => '5'])->assertStatus(419);
        $this->submit('fb-guard', ['rating' => '5'], [], ['Origin' => 'https://evil.example'])->assertForbidden();
        $this->submit('fb-guard', ['rating' => '6'])->assertStatus(422)->assertSee('Choose a rating from 1 to 5 stars.');
        $this->submit('fb-guard', ['rating' => '4', 'comment' => str_repeat('a', 1001)])->assertStatus(422);
        $this->submit('fb-guard', ['rating' => '4', 'branch' => 'nowhere'])->assertStatus(422);
        $this->assertSame(0, CustomerFeedback::acrossTenants()->where('tenant_id', $r->tenant->id)->count());

        // The form token is single use.
        $page = $this->feedbackPage('fb-guard');
        [$token, $nonce] = $this->formFrom($page, '/feedback');
        $cookies = [config('customers.form_cookie') => $nonce];
        $this->withHeaders($this->origin())->withBrowser($cookies)->post(route('customer.feedback.store', ['restaurant' => 'fb-guard']), ['form_token' => $token, 'rating' => '5'])->assertStatus(303);
        $this->withHeaders($this->origin())->withBrowser($cookies)->post(route('customer.feedback.store', ['restaurant' => 'fb-guard']), ['form_token' => $token, 'rating' => '5'])->assertStatus(419);

        // Per-IP limit.
        RateLimiter::clear('feedback');
        foreach (range(1, (int) config('operations.feedback_per_ip_per_hour')) as $i) {
            $this->withHeaders($this->origin())->withBrowser([])->post(route('customer.feedback.store', ['restaurant' => 'fb-guard']), ['rating' => '5']);
        }
        $this->withHeaders($this->origin())->withBrowser([])->post(route('customer.feedback.store', ['restaurant' => 'fb-guard']), ['rating' => '5'])->assertStatus(429);
    }

    public function test_one_feedback_per_browser_branch_and_day(): void
    {
        $r = $this->livePortal('fb-once')['r'];
        $visitor = $this->visitor($r);
        $service = app(FeedbackService::class);

        $service->submit($r->tenant, $r->branch, null, $visitor, null, 5, 'Great', false, 'en');
        try {
            $service->submit($r->tenant, $r->branch, null, $visitor, null, 2, 'Changed my mind', false, 'en');
            $this->fail('duplicate accepted');
        } catch (FeedbackRejected $e) {
            $this->assertSame('duplicate', $e->reason);
        }
        // Another branch (or the whole restaurant), another browser or another day is fine.
        $service->submit($r->tenant, null, null, $visitor, null, 4, null, false, 'en');
        $service->submit($r->tenant, $r->branch, null, $this->visitor($r), null, 3, null, false, 'en');
        $this->travel(1)->days();
        $service->submit($r->tenant, $r->branch, null, $visitor, null, 5, null, false, 'en');

        $this->assertSame(4, CustomerFeedback::acrossTenants()->where('tenant_id', $r->tenant->id)->count());
    }

    public function test_a_signed_in_customer_gets_a_reply_by_email_only_when_they_asked(): void
    {
        $r = $this->livePortal('fb-reply')['r'];
        $this->enableEmail();
        $cookies = $this->signIn('fb-reply', 'neema@example.com');

        $this->feedbackPage('fb-reply', $cookies)->assertSee('E-mail me a reply');
        $this->submit('fb-reply', ['rating' => '4', 'comment' => 'Nice chai', 'wants_reply' => '1'], $cookies)->assertStatus(303);
        $feedback = $this->only($r);
        $this->assertNotNull($feedback->customer_id);
        $this->assertTrue((bool) $feedback->wants_reply);

        Notification::fake();
        $this->actingAs($r->owner)->get($this->tenantUrl($r->tenant, 'feedback/'.$feedback->public_id))->assertOk()->assertSee('Nice chai');
        $this->assertSame('read', $feedback->fresh()->status->value);
        $this->actingAs($r->owner)->post($this->tenantUrl($r->tenant, 'feedback/'.$feedback->public_id.'/responses'), ['response' => 'Asante! See you soon.'])
            ->assertRedirect()->assertSessionHas('status');

        Notification::assertSentOnDemand(OperationalMail::class, fn (OperationalMail $m, array $c, object $n) => ($n->routes['mail'] ?? null) === 'neema@example.com');
        $this->assertSame('responded', $feedback->fresh()->status->value);
        $this->assertTrue(ActivityLog::query()->where('tenant_id', $r->tenant->id)->where('action', 'feedback.responded')->exists());

        // The reply is on the customer's account page.
        $this->withHeaders($this->phone())->withBrowser($cookies)->get(route('customer.account', ['restaurant' => 'fb-reply']))
            ->assertOk()->assertSee('My feedback')->assertSee('Asante! See you soon.');
    }

    public function test_a_reply_to_feedback_without_consent_is_not_emailed(): void
    {
        $r = $this->livePortal('fb-noconsent')['r'];
        $customer = $this->verifiedCustomer($r, 'juma@example.com');
        $feedback = app(FeedbackService::class)->submit($r->tenant, $r->branch, $customer, null, null, 2, 'Too salty', false, 'en');
        Notification::fake();

        $this->actingAs($r->owner)->post($this->tenantUrl($r->tenant, 'feedback/'.$feedback->public_id.'/responses'), ['response' => 'Sorry, we will check.'])->assertRedirect();

        Notification::assertNothingSent();
        $this->assertNull(FeedbackResponse::acrossTenants()->where('feedback_id', $feedback->id)->value('notified_at'));
    }

    public function test_staff_see_and_moderate_feedback_only_with_permission_and_in_their_branches(): void
    {
        $r = $this->livePortal('fb-staff')['r'];
        $second = $this->addBranch($r->tenant, 'Mlimani');
        $service = app(FeedbackService::class);
        $here = $service->submit($r->tenant, $r->branch, null, $this->visitor($r), null, 5, 'Main branch rocks', false, 'en');
        $there = $service->submit($r->tenant, $second, null, $this->visitor($r), null, 3, 'Mlimani was ok', false, 'en');

        $manager = $this->limitToBranches($this->addMember($r->tenant, 'branch_manager'), [$second])->user;
        $this->actingAs($manager)->get($this->tenantUrl($r->tenant, 'feedback'))->assertOk()->assertSee('Mlimani was ok')->assertDontSee('Main branch rocks');
        $this->actingAs($manager)->get($this->tenantUrl($r->tenant, 'feedback/'.$here->public_id))->assertNotFound();
        $this->actingAs($manager)->post($this->tenantUrl($r->tenant, 'feedback/'.$here->public_id.'/hide'))->assertForbidden();
        $this->assertSame('new', $here->fresh()->status->value);

        // Hide as spam, then restore; replying to hidden feedback is refused.
        $this->actingAs($manager)->post($this->tenantUrl($r->tenant, 'feedback/'.$there->public_id.'/hide'), ['reason' => 'spam'])->assertRedirect();
        $this->assertSame('hidden', $there->fresh()->status->value);
        $this->actingAs($manager)->from($this->tenantUrl($r->tenant, 'feedback/'.$there->public_id))
            ->post($this->tenantUrl($r->tenant, 'feedback/'.$there->public_id.'/responses'), ['response' => 'Hi'])->assertSessionHasErrors();
        $this->actingAs($manager)->post($this->tenantUrl($r->tenant, 'feedback/'.$there->public_id.'/restore'))->assertRedirect();
        $this->actingAs($manager)->post($this->tenantUrl($r->tenant, 'feedback/'.$there->public_id.'/archive'))->assertRedirect();
        $this->assertSame('archived', $there->fresh()->status->value);
        $this->assertSame(3, ActivityLog::query()->where('tenant_id', $r->tenant->id)->whereIn('action', ['feedback.hidden', 'feedback.restored', 'feedback.archived'])->count());

        // An analyst may read but not reply; a waiter sees nothing.
        $analyst = $this->addMember($r->tenant, 'analyst')->user;
        $this->actingAs($analyst)->get($this->tenantUrl($r->tenant, 'feedback/'.$here->public_id))->assertOk()->assertDontSee('Save reply');
        $this->actingAs($analyst)->post($this->tenantUrl($r->tenant, 'feedback/'.$here->public_id.'/responses'), ['response' => 'x'])->assertForbidden();
        $waiter = $this->addMember($r->tenant, 'waiter')->user;
        $this->actingAs($waiter)->get($this->tenantUrl($r->tenant, 'feedback'))->assertForbidden();

        // Another restaurant's owner cannot open it.
        $other = $this->livePortal('fb-staff-other')['r'];
        $this->actingAs($other->owner)->get($this->tenantUrl($other->tenant, 'feedback/'.$here->public_id))->assertNotFound();
    }

    public function test_review_links_are_https_only_and_managed_by_settings_staff(): void
    {
        $r = $this->livePortal('fb-links')['r'];
        $url = $this->tenantUrl($r->tenant, 'feedback/review-links');

        foreach (['http://g.page/x', 'javascript:alert(1)', 'https://localhost/x', 'https://127.0.0.1/x', 'not a url'] as $bad) {
            $this->actingAs($r->owner)->from($url)->post($url, ['provider' => 'google', 'url' => $bad])->assertSessionHasErrors();
        }
        $this->actingAs($r->owner)->from($url)->post($url, ['provider' => 'tripadvisor', 'url' => 'https://www.tripadvisor.com/Restaurant_Review-mama'])->assertSessionHasNoErrors();
        $link = ReviewLink::acrossTenants()->where('tenant_id', $r->tenant->id)->sole();
        $this->assertTrue(ActivityLog::query()->where('tenant_id', $r->tenant->id)->where('action', 'review_link.created')->exists());

        $analyst = $this->addMember($r->tenant, 'analyst')->user;
        $this->actingAs($analyst)->post($url, ['provider' => 'google', 'url' => 'https://g.page/x'])->assertForbidden();

        $this->actingAs($r->owner)->delete($url.'/'.$link->public_id)->assertRedirect();
        $this->assertSame(0, ReviewLink::acrossTenants()->where('tenant_id', $r->tenant->id)->count());
    }

    public function test_staff_notification_can_be_switched_off(): void
    {
        $r = $this->livePortal('fb-quiet')['r'];
        $this->actingAs($r->owner)->put($this->tenantUrl($r->tenant, 'feedback/settings'), ['notify' => '0'])->assertRedirect();
        app()->forgetScopedInstances();
        $this->enableEmail();

        app(FeedbackService::class)->submit($r->tenant, $r->branch, null, null, null, 5, null, false, 'en');

        Notification::assertNothingSent();
    }

    public function test_erasure_and_retention_keep_the_rating_and_remove_the_person(): void
    {
        $r = $this->livePortal('fb-erase')['r'];
        $customer = $this->verifiedCustomer($r, 'erase@example.com');
        $mine = app(FeedbackService::class)->submit($r->tenant, $r->branch, $customer, null, null, 2, 'Call me on 0700000000', true, 'en');

        $this->inTenant($r->tenant, fn () => app(CustomerPrivacyService::class)->erase($customer->fresh(), CustomerPrivacyService::BY_CUSTOMER));
        $mine->refresh();
        $this->assertNull($mine->comment);
        $this->assertNotNull($mine->comment_erased_at);
        $this->assertSame(2, $mine->rating);
        $this->assertFalse((bool) $mine->wants_reply);

        // Retention: after 24 months the comment, replies and links to a person are removed.
        $old = app(FeedbackService::class)->submit($r->tenant, $r->branch, null, $this->visitor($r), null, 5, 'Lovely', false, 'en');
        $this->inTenant($r->tenant, fn () => app(FeedbackService::class)->respond($r->tenant, $old, $r->owner, 'Thanks'));
        $this->travel(25)->months();
        dispatch(new ApplyFeedbackRetentionJob);

        $old->refresh();
        $this->assertNull($old->comment);
        $this->assertNull($old->visitor_id);
        $this->assertNull($old->dedupe_key);
        $this->assertSame(5, $old->rating);
        $this->assertSame(0, FeedbackResponse::acrossTenants()->where('feedback_id', $old->id)->count());
    }

    public function test_the_feedback_qr_code_opens_the_feedback_form_and_counts_in_reports(): void
    {
        $live = $this->livePortal('fb-qr');
        $r = $live['r'];
        $code = $this->qr($r, ['type' => 'feedback', 'branch' => $r->branch->public_id, 'name' => 'Receipts']);
        $this->assertSame('feedback', $code->type->value);

        $scan = $this->withHeaders($this->phone())->get('/q/'.$code->public_token);
        $scan->assertRedirect();
        $this->assertStringContainsString('/r/fb-qr/feedback', (string) $scan->headers->get('Location'));

        // A feedback code cannot point at a table.
        try {
            $this->qr($r, ['type' => 'feedback', 'branch' => $r->branch->public_id, 'table' => $live['table']->public_id]);
            $this->fail('table accepted');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('table', strtolower($e->getMessage()));
        }

        app(FeedbackService::class)->submit($r->tenant, $r->branch, null, null, $code, 4, null, false, 'en');
        $this->aggregate($r, now($r->tenant->timezone)->format('Y-m-d'));
        $this->assertSame('1', $this->figure($r, now($r->tenant->timezone)->format('Y-m-d'), M::FEEDBACK_COUNT));
        $this->assertSame('1', $this->figure($r, now($r->tenant->timezone)->format('Y-m-d'), M::SCANS));
    }
}
