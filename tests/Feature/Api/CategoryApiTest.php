<?php

use App\Models\Category;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user, ['*']);
});

test('lists categories with optional type filter', function () {
    $this->getJson('/api/v1/categories')->assertOk()->assertJsonCount(13, 'data');
    $this->getJson('/api/v1/categories?type=income')->assertOk()->assertJsonCount(5, 'data');
    $this->getJson('/api/v1/categories?type=expense')->assertOk()->assertJsonCount(8, 'data');
});

test('creates a custom category', function () {
    $this->postJson('/api/v1/categories', [
        'name' => 'Charity',
        'type' => 'expense',
        'color' => '#f59e0b',
    ])->assertCreated()
        ->assertJsonPath('data.name', 'Charity')
        ->assertJsonPath('data.is_system', false);
});

test('cannot update or delete system categories', function () {
    $system = $this->user->categories()->where('is_system', true)->first();

    $this->putJson("/api/v1/categories/{$system->id}", [
        'name' => 'Hacked',
        'type' => $system->type,
        'color' => '#000000',
    ])->assertForbidden();

    $this->deleteJson("/api/v1/categories/{$system->id}")->assertForbidden();
});

test('updates and deletes own custom category', function () {
    $category = Category::factory()->for($this->user)->create([
        'name' => 'Books', 'type' => 'expense', 'is_system' => false,
    ]);

    $this->putJson("/api/v1/categories/{$category->id}", [
        'name' => 'Reading', 'type' => 'expense', 'color' => '#6366f1',
    ])->assertOk()->assertJsonPath('data.name', 'Reading');

    $this->deleteJson("/api/v1/categories/{$category->id}")->assertNoContent();
    $this->assertDatabaseMissing('categories', ['id' => $category->id]);
});

test('cannot touch other users categories', function () {
    $other = Category::factory()->for(User::factory()->create())->create([
        'type' => 'expense', 'is_system' => false,
    ]);

    $this->deleteJson("/api/v1/categories/{$other->id}")->assertNotFound();
});
