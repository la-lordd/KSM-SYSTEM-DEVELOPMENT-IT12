<?php

namespace Tests\Feature;

use Tests\TestCase;

class PublicPagesTest extends TestCase
{
    public function test_about_and_contact_pages_load_from_the_landing_navigation(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee(route('about'), false)
            ->assertSee(route('contact'), false);

        $this->get(route('about'))
            ->assertOk()
            ->assertSee('About KSM Sand &amp; Gravel', false)
            ->assertSee('Del Pillar Extension, Davao City');

        $this->get(route('contact'))
            ->assertOk()
            ->assertSee('Contact KSM Sand &amp; Gravel', false)
            ->assertSee('Monday to Saturday, 7:00 AM to 5:00 PM');
    }
}
