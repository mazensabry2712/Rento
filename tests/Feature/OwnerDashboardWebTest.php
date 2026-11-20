<?php

use Illuminate\\Foundation\\Testing\\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('serves the owner dashboard shell and login path without a web session', function (): void {
    $this->withoutVite();

    $this->get('/owner')
        ->assertOk()
        ->assertSee('owner-app')
        ->assertSee('RENTO | لوحة المالك');

    $this->get('/owner/login')
        ->assertOk()
        ->assertSee('owner-app');
});
