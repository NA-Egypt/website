<?php

namespace Tests\Feature;

use App\Livewire\MeetingFilter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Tests\TestCase;

class ZoomPhoneGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_guide_is_offered_only_with_online_meetings(): void
    {
        Livewire::test(MeetingFilter::class)->assertDontSee('data-zoom-guide', false);

        Livewire::withQueryParams(['virtualOnly' => 'true'])->test(MeetingFilter::class)
            ->assertSee('data-zoom-guide', false)
            ->assertSee(__('messages.zoom_guide_open'));
    }

    public function test_guide_is_complete_in_both_languages(): void
    {
        foreach (['ar' => 'ثبّت تطبيق زووم', 'en' => 'Install the Zoom app'] as $locale => $firstStep) {
            app()->setLocale($locale);
            $html = view('components.frontend.zoom-phone-guide')->render();

            $this->assertStringContainsString($firstStep, $html);
            $this->assertSame(6, substr_count($html, '<h3>'));
            $this->assertStringNotContainsString('messages.zoom_guide', $html);
            $this->assertStringContainsString('<bdi class="zg-key" lang="en">Zoom Workplace</bdi>', $html);
            $this->assertStringContainsString('https://play.google.com/store/apps/details?id=us.zoom.videomeetings', $html);
            $this->assertStringContainsString('https://apps.apple.com/app/id546505307', $html);
        }
    }

    public function test_guide_is_on_the_schedule_page_outside_the_refreshing_list(): void
    {
        $html = $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class])
            ->get(route('frontend.meetings'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'id="zoomGuide"'));
        $this->assertStringNotContainsString('id="zoomGuide"', Livewire::test(MeetingFilter::class)->html());
    }
}
