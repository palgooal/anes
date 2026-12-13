<?php

namespace Tests\Feature\Rtc;

use App\Models\Booking;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\Support\RtcMeetingFixture;
use Tests\TestCase;

/**
 * RTC-07 F4 (FRONTEND 2.1, 2.2, 2.6 and 2.7): the meeting part of the dashboard cards, the
 * administrator's integrated-meeting card and the central setting card. The channel is resolved on
 * the server from loaded rows (RtcChannel::resolveLoaded); the meeting page and R9 to R12 decide
 * access again, so these tests check what reaches the HTML, not a security control.
 */
class RtcDashboardCardsTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;
    use RtcMeetingFixture;

    private const PREPARING = 'رابط الجلسة قيد التجهيز';

    private const UNAVAILABLE = 'الجلسة المدمجة غير متاحة مؤقتًا، وستتواصل معك الجمعية';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMeeting();
    }

    protected function tearDown(): void
    {
        $this->removeRowsBlockingRollback();
        parent::tearDown();
    }

    /** The beneficiary's two pages that list their bookings. */
    private function beneficiaryPages(): array
    {
        return [$this->actingAs($this->patient)->get(route('portal'))->assertOk(), $this->actingAs($this->patient)->get(route('portal.bookings'))->assertOk()];
    }

    private function providerPage(): TestResponse
    {
        return $this->actingAs($this->guide)->get(route('staff.dashboard'))->assertOk();
    }

    /** No address, key or token of the media service reaches a page (N-01-C08, D-08). */
    private function assertNothingSecret(TestResponse $page): void
    {
        $page->assertDontSee('wss://', false)->assertDontSee('rtc.example.test', false)->assertDontSee('turn.example.test', false)
            ->assertDontSee('APItest', false)->assertDontSee(config('anis_rtc.livekit.api_secret'), false)->assertDontSee(config('anis_rtc.deadline_key'), false);
    }

    public function test_the_beneficiary_card_follows_the_channel_and_the_time(): void
    {
        $meeting = $this->meeting();
        $page = route('rtc.meeting', $meeting->id);

        $this->at('05:00:00');
        foreach ($this->beneficiaryPages() as $response) {
            $response->assertSee('جلسة عبر أنيس')->assertSee('يمكنك فحص الأجهزة قبل الموعد بعشر دقائق')
                ->assertDontSee($page, false)->assertDontSee(self::PREPARING);
            $this->assertNothingSecret($response);
        }

        $this->at('05:52:00');
        foreach ($this->beneficiaryPages() as $response) {
            $response->assertSee('فحص الأجهزة')->assertSee($page, false)->assertDontSee('الدخول إلى الجلسة')->assertDontSee(self::PREPARING);
        }

        $this->at('06:01:00');
        foreach ($this->beneficiaryPages() as $response) {
            $response->assertSee('الدخول إلى الجلسة')->assertSee($page, false);
        }
    }

    public function test_the_provider_card_follows_the_same_rules_and_the_eligibility(): void
    {
        $meeting = $this->meeting();
        $page = route('rtc.meeting', $meeting->id);

        $this->at('05:52:00');
        $this->providerPage()->assertSee('جلسة عبر أنيس')->assertSee('فحص الأجهزة')->assertSee($page, false)->assertDontSee(self::PREPARING);

        // M-1: a provider no longer eligible keeps the booking listed, without the button.
        $this->service->providers()->detach($this->provider);
        $response = $this->providerPage()->assertSee($meeting->reference)->assertSee('جلسة عبر أنيس')->assertDontSee($page, false);
        $this->assertNothingSecret($response);
    }

    public function test_a_pinned_booking_shows_the_unavailable_state_while_the_switch_is_off(): void
    {
        $meeting = $this->meeting();
        config(['anis_rtc.enabled' => false]);

        $this->at('06:01:00');
        foreach ([...$this->beneficiaryPages(), $this->providerPage()] as $response) {
            $response->assertSee(self::UNAVAILABLE)->assertDontSee(route('rtc.meeting', $meeting->id), false)
                ->assertDontSee(self::PREPARING)->assertDontSee('جلسة عبر أنيس');
        }
    }

    /** VER-FE-06 at card level: no way back into a meeting that ended or a booking that changed. */
    public function test_no_join_button_after_the_end_a_switch_or_a_cancellation(): void
    {
        $ended = $this->meeting('06:00');
        $switched = $this->meeting('08:00', [], ['status' => 'ended', 'end_reason' => 'switched_to_link']);
        $cancelled = $this->meeting('10:00', ['status' => 'cancelled']);

        $this->at('07:00:01');
        foreach ([...$this->beneficiaryPages(), $this->providerPage()] as $response) {
            foreach ([$ended, $switched, $cancelled] as $booking) {
                $response->assertDontSee(route('rtc.meeting', $booking->id), false);
            }
        }
        // After a switch the external-link card takes over (LNK-4), unchanged.
        $this->providerPage()->assertSee(self::PREPARING);
    }

    public function test_a_booking_pinned_to_the_external_link_keeps_its_card(): void
    {
        $linked = Booking::factory()->create([
            'service_id' => $this->service->id, 'reserved_provider_id' => $this->provider->id, 'user_id' => $this->patient->id,
            'status' => 'confirmed', 'confirmed_at' => now(), 'reference' => 'ANS-LNKCARD1', 'assigned_at' => now(),
            'starts_at' => '2026-12-06 06:00:00', 'ends_at' => '2026-12-06 07:00:00', 'duration_minutes' => 60, 'buffer_minutes' => 10, 'is_demo' => true,
        ]);

        $this->at('05:52:00');
        foreach ([...$this->beneficiaryPages(), $this->providerPage()] as $response) {
            $response->assertSee(self::PREPARING)->assertDontSee('جلسة عبر أنيس')->assertDontSee(route('rtc.meeting', $linked->id), false);
        }
    }

    /** One withExists and the eager loads: the number of queries does not grow with the list. */
    public function test_the_lists_resolve_the_channel_without_a_query_per_booking(): void
    {
        $this->meeting('06:00');
        $this->at('05:00:00');
        $queries = function (string $route, $user): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($user)->get(route($route))->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };
        $before = ['portal' => $queries('portal', $this->patient), 'portal.bookings' => $queries('portal.bookings', $this->patient), 'staff.dashboard' => $queries('staff.dashboard', $this->guide)];

        foreach (['07:00', '08:00', '09:00', '10:00'] as $start) {
            $this->meeting($start);
        }
        $this->assertSame($before, ['portal' => $queries('portal', $this->patient), 'portal.bookings' => $queries('portal.bookings', $this->patient), 'staff.dashboard' => $queries('staff.dashboard', $this->guide)]);
    }

    public function test_the_booking_page_shows_the_integrated_meeting_card_instead_of_the_link_form(): void
    {
        $meeting = $this->meeting();
        $this->at('05:00:00');

        $response = $this->actingAs($this->admin)->get(route('staff.bookings.show', $meeting->reference))->assertOk()
            ->assertSee('data-rtc-admin', false)->assertSee('جلسة أنيس')
            ->assertSee('data-state-url="'.route('staff.bookings.rtc', $meeting->reference, false).'"', false)
            ->assertSee('data-end-url="'.route('staff.bookings.rtc.end', $meeting->reference, false).'"', false)
            ->assertSee('data-switch-url="'.route('staff.bookings.rtc.switch', $meeting->reference, false).'"', false)
            ->assertSee('التحويل نهائي لهذا الحجز ولا يمكن العودة إلى جلسة أنيس')
            ->assertSee('الجلسة عبر أنيس — لا حاجة إلى رابط')->assertDontSee('name="meeting_url"', false)
            ->assertDontSee('>دون رابط</span>', false);
        $this->assertNothingSecret($response);

        // Owner decision Q6 (RTC-07 F6): no "no link" pill while the booking is held in ANIS, available or not.
        config(['anis_rtc.enabled' => false]);
        $this->actingAs($this->admin)->get(route('staff.bookings.show', $meeting->reference))->assertOk()
            ->assertSee('data-rtc-admin', false)->assertSee('التحويل الدائم إلى الرابط الخارجي')->assertDontSee('name="meeting_url"', false)
            ->assertDontSee('>دون رابط</span>', false);
    }

    public function test_a_booking_on_the_external_link_keeps_the_link_form_and_no_meeting_card(): void
    {
        $linked = Booking::factory()->create([
            'service_id' => $this->service->id, 'reserved_provider_id' => $this->provider->id, 'user_id' => $this->patient->id,
            'status' => 'confirmed', 'confirmed_at' => now(), 'reference' => 'ANS-LNKCARD2', 'assigned_at' => now(),
            'starts_at' => '2026-12-06 06:00:00', 'ends_at' => '2026-12-06 07:00:00', 'duration_minutes' => 60, 'buffer_minutes' => 10, 'is_demo' => true,
        ]);
        $this->at('05:00:00');

        $this->actingAs($this->admin)->get(route('staff.bookings.show', $linked->reference))->assertOk()
            ->assertSee('name="meeting_url"', false)->assertDontSee('data-rtc-admin', false)->assertDontSee('لا حاجة إلى رابط')
            ->assertSee('>دون رابط</span>', false);
    }

    /** VER-BE-27 (interface): the card is for the administrator; R12 and RtcChannelSetting decide. */
    public function test_the_readiness_page_carries_the_meeting_setting_card_for_the_administrator_only(): void
    {
        $response = $this->actingAs($this->admin)->get(route('staff.bookings.readiness'))->assertOk()
            ->assertSee('data-meeting-settings', false)->assertSee('data-url="'.route('staff.settings.meetings', [], false).'"', false)
            ->assertSee('وسيلة الاجتماع')->assertSee('يُدار تقنيًا ولا يمكن تغييره من هنا')
            ->assertSee('يسري التغيير على الحجوزات التي تُؤكَّد بعد الحفظ فقط، ولا يغيّر وسيلة أي حجز قائم');
        $this->assertNothingSecret($response);

        $this->actingAs($this->guide)->get(route('staff.bookings.readiness'))->assertForbidden();
        $this->actingAs($this->guide)->get(route('staff.dashboard'))->assertOk()->assertDontSee('data-meeting-settings', false)->assertDontSee('data-rtc-admin', false);
    }
}
