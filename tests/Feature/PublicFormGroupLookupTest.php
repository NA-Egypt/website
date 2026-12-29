<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\CustomForm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Tests\TestCase;

class PublicFormGroupLookupTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_public_form_offers_every_option_not_only_the_first_fifty(): void
    {
        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);
        $user = User::factory()->create();
        foreach (range(101, 160) as $number) {
            City::create(['ar_name' => "City {$number}", 'en_name' => "City {$number}"]);
        }
        $form = CustomForm::create(['title' => 'Survey', 'slug' => 'survey', 'status' => 'published', 'type' => 'survey', 'user_id' => $user->id]);
        $form->fields()->create(['type' => 'cities', 'label' => 'City', 'required' => false, 'order' => 1]);

        $this->get(route('forms.show.public', 'survey'))->assertOk()->assertSee('City 101')->assertSee('City 160');
    }

    public function test_the_lookup_finds_records_saved_before_the_search_column_existed(): void
    {
        foreach (['القبة' => 'Kobba', 'العباسية' => 'Abbasia', 'الهرم' => 'Haram'] as $arabic => $english) {
            City::create(['ar_name' => $arabic, 'en_name' => $english]);
        }
        City::query()->toBase()->update(['search_text' => null]);

        foreach (['القبه' => 'القبة', 'abbas' => 'العباسية'] as $typed => $expected) {
            $this->getJson(route('lookup.search', ['entity' => 'cities', 'q' => $typed]))->assertOk()
                ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.ar_name', $expected);
        }

        $page = $this->getJson(route('lookup.search', ['entity' => 'cities', 'per_page' => 2, 'page' => 2]))->assertOk()
            ->assertJsonPath('meta', ['current_page' => 2, 'last_page' => 2, 'per_page' => 2, 'total' => 3])
            ->assertJsonCount(1, 'data');
        $this->assertSame(['id', 'ar_name', 'en_name'], array_keys($page->json('data.0')));
    }
}
