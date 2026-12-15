<?php

namespace Tests\Feature\Landing;

use App\Support\Landing\LegalText;
use Tests\TestCase;

/** The privacy notice and the terms of service: public, marked while unfinished, never online with open points. */
class LegalPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['landing.enabled' => true, 'landing.registration' => true, 'landing.whatsapp' => '250700000001', 'landing.email' => 'hello@example.test']);
    }

    public function test_the_texts_are_shown_with_contacts_and_marked_open_points_on_a_development_computer(): void
    {
        config(['landing.legal_drafts' => true]);
        foreach (LegalText::TITLES as $name => $title) {
            $html = $this->get('/'.$name)->assertOk()->assertSee($title)->assertSee('+250 700 000 001')->assertSee('hello@example.test')->getContent();
            $this->assertStringNotContainsString('{phone}', $html);
            $this->assertStringNotContainsString('{email}', $html);
            $this->assertSame(LegalText::openPoints($name), substr_count($html, '<mark>'), 'Every open point is marked.');
        }
        $this->get('/terms')->assertSee('href="/privacy"', false)->assertSee('45,000 RWF')->assertSee('750,000 RWF');
        foreach (['/', '/login', '/register'] as $page) {
            $this->get($page)->assertOk()->assertSee(route('legal', 'privacy'))->assertSee(route('legal', 'terms'));
        }
    }

    public function test_an_unfinished_text_stays_offline_and_unlinked(): void
    {
        foreach (array_keys(LegalText::TITLES) as $name) {
            $open = LegalText::openPoints($name) > 0;
            $this->get('/'.$name)->assertStatus($open ? 404 : 200);
            $login = $this->get('/login')->assertOk();
            $open ? $login->assertDontSee(route('legal', $name)) : $login->assertSee(route('legal', $name));
        }
    }

    public function test_a_missing_contact_keeps_the_texts_offline(): void
    {
        config(['landing.email' => null]);
        $this->assertGreaterThan(0, LegalText::openPoints('privacy'));
        $this->get('/privacy')->assertNotFound();
        $this->get('/terms')->assertNotFound();
    }

    public function test_switched_off_with_the_landing_page(): void
    {
        config(['landing.legal_drafts' => true]);
        config(['landing.enabled' => false]);
        $this->get('/privacy')->assertNotFound();
        $this->get('/login')->assertOk()->assertDontSee(route('legal', 'privacy'));
    }
}
