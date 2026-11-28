<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Pages\Messagerie;
use App\Models\MessageInterne;
use App\Models\User;
use App\Notifications\NotificationEquipe;
use App\Services\MessagerieInterne;
use App\Support\Permissions;
use Database\Seeders\RoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class MessagerieInterneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Permissions::synchroniser();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function membre(Role $role, string $nom): User
    {
        return tap(User::factory()->create(['name' => $nom]), fn (User $u) => $u->assignRole($role->value));
    }

    public function test_un_membre_autorise_ecrit_a_un_collegue_qui_est_prevenu(): void
    {
        Notification::fake();
        $admin = $this->membre(Role::Administrateur, 'Nadia Admin');
        $caissiere = $this->membre(Role::Caissiere, 'Awa Caisse');

        $this->actingAs($admin)->get(Messagerie::getUrl())->assertOk()->assertSee('Awa Caisse');
        Livewire::test(Messagerie::class)
            ->call('ouvrir', $caissiere->id)
            ->set('texte', 'Peux-tu vérifier le retrait de ce matin ?')
            ->call('envoyer')
            ->assertHasNoErrors()
            ->assertSee('Peux-tu vérifier le retrait de ce matin ?');

        $this->assertSame(1, MessageInterne::where('expediteur_id', $admin->id)->where('destinataire_id', $caissiere->id)->count());
        Notification::assertSentTo($caissiere, NotificationEquipe::class);

        // Un second message non lu ne sonne pas une deuxième fois
        app(MessagerieInterne::class)->envoyer($admin, $caissiere, 'Merci !');
        Notification::assertSentToTimes($caissiere, NotificationEquipe::class, 1);
    }

    public function test_sans_la_permission_on_lit_mais_on_ne_peut_pas_ecrire(): void
    {
        $admin = $this->membre(Role::Administrateur, 'Nadia Admin');
        $caissiere = $this->membre(Role::Caissiere, 'Awa Caisse');
        app(MessagerieInterne::class)->envoyer($admin, $caissiere, 'Bonjour Awa');
        $this->assertSame(1, app(MessagerieInterne::class)->nonLus($caissiere));

        $this->actingAs($caissiere);
        Livewire::test(Messagerie::class)
            ->call('ouvrir', $admin->id)
            ->assertSee('Bonjour Awa')
            ->assertSee('Lecture seule')
            ->set('texte', 'Réponse interdite')
            ->call('envoyer');

        $this->assertSame(0, MessageInterne::where('expediteur_id', $caissiere->id)->count());
        $this->assertSame(0, app(MessagerieInterne::class)->nonLus($caissiere));   // ouvert = lu
        $this->assertNotNull(MessageInterne::first()->lu_le);
    }

    public function test_la_permission_donnee_au_role_autorise_l_ecriture(): void
    {
        $admin = $this->membre(Role::Administrateur, 'Nadia Admin');
        $caissiere = $this->membre(Role::Caissiere, 'Awa Caisse');
        \Spatie\Permission\Models\Role::findByName(Role::Caissiere->value)->givePermissionTo(MessagerieInterne::PERMISSION);

        app(MessagerieInterne::class)->envoyer($caissiere->fresh(), $admin, 'C’est vérifié.');

        $this->assertSame(1, MessageInterne::where('expediteur_id', $caissiere->id)->count());
    }

    public function test_on_ne_peut_pas_ecrire_a_un_client(): void
    {
        $admin = $this->membre(Role::Administrateur, 'Nadia Admin');
        $client = $this->membre(Role::Client, 'Client Externe');

        $this->expectException(AuthorizationException::class);
        app(MessagerieInterne::class)->envoyer($admin, $client, 'Bonjour');
    }

    public function test_un_client_n_accede_pas_a_la_messagerie(): void
    {
        $this->actingAs($this->membre(Role::Client, 'Client'))->get(Messagerie::getUrl())->assertForbidden();
    }

    public function test_le_menu_affiche_les_messages_non_lus(): void
    {
        $admin = $this->membre(Role::Administrateur, 'Nadia Admin');
        $autre = $this->membre(Role::Administrateur, 'Koffi Admin');
        app(MessagerieInterne::class)->envoyer($admin, $autre, 'Un');
        app(MessagerieInterne::class)->envoyer($admin, $autre, 'Deux');

        $this->actingAs($autre);
        $this->assertSame('2', Messagerie::getNavigationBadge());
    }
}
