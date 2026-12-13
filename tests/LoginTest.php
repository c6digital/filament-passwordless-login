<?php

use App\Models\User;
use C6Digital\PasswordlessLogin\Mail\LoginLink;
use C6Digital\PasswordlessLogin\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

function makeUser(): User
{
    return User::create([
        'name' => 'Ada',
        'email' => 'ada@example.com',
        'password' => 'password',
    ]);
}

it('registers the passwordless login page on the panel', function () {
    expect(Filament::getPanel('admin')->getLoginRouteAction())->toBe(Login::class);
});

it('renders the login page', function () {
    $this->get(Filament::getPanel('admin')->getLoginUrl())
        ->assertSuccessful()
        ->assertSeeLivewire(Login::class);
});

it('queues a login link for a known email address', function () {
    Mail::fake();

    $user = makeUser();

    Livewire::test(Login::class)
        ->set('email', 'ada@example.com')
        ->call('authenticate')
        ->assertHasNoErrors()
        ->assertSet('sent', true);

    Mail::assertQueued(
        LoginLink::class,
        fn (LoginLink $mail) => $mail->hasTo('ada@example.com') && $mail->user->is($user),
    );
});

it('does not reveal whether an email address is registered', function () {
    Mail::fake();

    Livewire::test(Login::class)
        ->set('email', 'nobody@example.com')
        ->call('authenticate')
        ->assertHasNoErrors()
        ->assertSet('sent', true);

    Mail::assertNothingQueued();
});

it('validates the email address', function () {
    Mail::fake();

    Livewire::test(Login::class)
        ->set('email', 'not-an-email')
        ->call('authenticate')
        ->assertHasErrors(['email'])
        ->assertSet('sent', false);

    Mail::assertNothingQueued();
});

it('stops sending links after five attempts', function () {
    Mail::fake();

    makeUser();

    $component = Livewire::test(Login::class);

    foreach (range(1, 7) as $attempt) {
        $component->set('email', 'ada@example.com')->call('authenticate');
    }

    Mail::assertQueuedCount(5);
});

it('authenticates a user visiting a signed login link', function () {
    $user = makeUser();

    $link = URL::temporarySignedRoute('filament.admin.auth.link', now()->addMinutes(30), $user);

    $this->get($link)->assertRedirect(Filament::getPanel('admin')->getUrl());

    $this->assertAuthenticatedAs($user);
});

it('rejects a login link with a tampered signature', function () {
    $user = makeUser();

    $link = URL::temporarySignedRoute('filament.admin.auth.link', now()->addMinutes(30), $user);

    $this->get($link . 'tampered')->assertForbidden();

    $this->assertGuest();
});

it('rejects an expired login link', function () {
    $user = makeUser();

    $link = URL::temporarySignedRoute('filament.admin.auth.link', now()->addMinutes(30), $user);

    $this->travel(31)->minutes();

    $this->get($link)->assertForbidden();

    $this->assertGuest();
});
