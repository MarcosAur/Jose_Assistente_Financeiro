<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class UsersCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_list_and_create_user_with_hashed_password(): void
    {
        $admin = User::factory()->create([
            'name' => 'Administrador',
            'email' => 'admin@example.com',
        ]);

        Livewire::actingAs($admin)
            ->test(ListUsers::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$admin]);

        Livewire::actingAs($admin)
            ->test(CreateUser::class)
            ->fillForm([
                'name' => 'Maria Silva',
                'email' => 'maria@example.com',
                'password' => 'segredo123',
                'password_confirmation' => 'segredo123',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = User::query()->where('email', 'maria@example.com')->firstOrFail();

        $this->assertSame('Maria Silva', $created->name);
        $this->assertTrue(Hash::check('segredo123', $created->password));
    }

    public function test_can_update_user_login_without_changing_password_and_can_update_password(): void
    {
        $admin = User::factory()->create([
            'name' => 'Administrador',
            'email' => 'admin@example.com',
            'password' => 'senha-antiga',
        ]);

        Livewire::actingAs($admin)
            ->test(EditUser::class, ['record' => $admin->getRouteKey()])
            ->fillForm([
                'name' => 'Admin Atualizado',
                'email' => 'novo-login@example.com',
                'password' => '',
                'password_confirmation' => '',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $admin->refresh();

        $this->assertSame('Admin Atualizado', $admin->name);
        $this->assertSame('novo-login@example.com', $admin->email);
        $this->assertTrue(Hash::check('senha-antiga', $admin->password));

        Livewire::actingAs($admin)
            ->test(EditUser::class, ['record' => $admin->getRouteKey()])
            ->fillForm([
                'name' => 'Admin Atualizado',
                'email' => 'novo-login@example.com',
                'password' => 'nova-senha-123',
                'password_confirmation' => 'nova-senha-123',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $admin->refresh();

        $this->assertTrue(Hash::check('nova-senha-123', $admin->password));
        $this->assertFalse(Hash::check('senha-antiga', $admin->password));
    }

    public function test_password_confirmation_and_unique_email_are_validated(): void
    {
        $admin = User::factory()->create(['email' => 'admin@example.com']);
        User::factory()->create(['email' => 'existente@example.com']);

        Livewire::actingAs($admin)
            ->test(CreateUser::class)
            ->fillForm([
                'name' => 'Teste',
                'email' => 'existente@example.com',
                'password' => 'segredo123',
                'password_confirmation' => 'diferente123',
            ])
            ->call('create')
            ->assertHasFormErrors(['email', 'password']);
    }

    public function test_cannot_delete_currently_authenticated_user_but_can_delete_other_users(): void
    {
        $admin = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($admin);

        $this->assertFalse(UserResource::canDelete($admin));
        $this->assertTrue(UserResource::canDelete($other));

        Livewire::actingAs($admin)
            ->test(ListUsers::class)
            ->assertTableActionHidden('delete', $admin)
            ->assertTableActionVisible('delete', $other)
            ->callTableAction('delete', $other);

        $this->assertDatabaseMissing('users', ['id' => $other->id]);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }
}
