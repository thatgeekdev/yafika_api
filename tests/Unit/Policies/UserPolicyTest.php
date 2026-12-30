<?php

use App\Models\User;
use App\Policies\UserPolicy;

beforeEach(function () {
    $this->policy = new UserPolicy;
    $this->ana = User::factory()->make(['id' => 1]);
    $this->bruno = User::factory()->make(['id' => 2]);
});

it('lets users see and change their own account', function () {
    expect($this->policy->view($this->ana, $this->ana))->toBeTrue()
        ->and($this->policy->update($this->ana, $this->ana))->toBeTrue();
});

it('stops users from seeing or changing another account', function () {
    expect($this->policy->view($this->ana, $this->bruno))->toBeFalse()
        ->and($this->policy->update($this->ana, $this->bruno))->toBeFalse();
});

it('does not let a suspended user change anything', function () {
    $suspended = User::factory()->suspended()->make(['id' => 3]);

    expect($this->policy->update($suspended, $suspended))->toBeFalse();
});

it('never lets anyone delete an account through the API', function () {
    expect($this->policy->delete($this->ana, $this->ana))->toBeFalse();
});

it('is the policy Laravel resolves for users', function () {
    expect(Gate::getPolicyFor(User::class))->toBeInstanceOf(UserPolicy::class);
});
