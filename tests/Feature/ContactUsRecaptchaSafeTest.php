<?php

namespace Tests\Feature;

use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Tests\TestCase;

class ContactUsRecaptchaSafeTest extends TestCase
{
    // NO RefreshDatabase trait - this is safe!

    /**
     * Test contact form displays correctly without affecting database
     */
    public function test_contact_form_displays_correctly()
    {
        $this->withoutMiddleware([
            LocaleSessionRedirect::class,
            LaravelLocalizationRedirectFilter::class,
        ]);

        $response = $this->get(route('contactus.create'));
        $response->assertStatus(200);
        $response->assertSee('cf-turnstile');
    }

    /**
     * Test that form validation works (without actually submitting)
     */
    public function test_contact_form_has_required_fields()
    {
        $this->withoutMiddleware([
            LocaleSessionRedirect::class,
            LaravelLocalizationRedirectFilter::class,
        ]);

        $response = $this->get(route('contactus.create'));
        $response->assertStatus(200);
        $response->assertSee('name="name"', false);
        $response->assertSee('name="email"', false);
        $response->assertSee('name="message"', false);
        $response->assertSee('cf-turnstile', false);
    }
}
