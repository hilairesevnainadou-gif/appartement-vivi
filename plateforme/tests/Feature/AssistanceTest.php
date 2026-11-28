<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Resources\Assistance\ConversationResource;
use App\Filament\Resources\Assistance\Pages\VoirConversation;
use App\Models\ConversationAssistance;
use App\Models\User;
use App\Notifications\NotificationEquipe;
use App\Notifications\ReponseAssistance;
use App\Services\Assistance;
use Database\Seeders\RoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class AssistanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function compte(Role $role): User
    {
        return tap(User::factory()->create(), fn (User $u) => $u->assignRole($role->value));
    }

    public function test_la_page_s_ouvre_avec_le_message_d_accueil(): void
    {
        $this->actingAs($this->compte(Role::Client))->get(route('assistance'))->assertOk()
            ->assertSee('Assistance VIVI')
            ->assertSee('Parler à un conseiller');

        $this->assertSame(1, ConversationAssistance::count());
    }

    public function test_il_faut_etre_connecte(): void
    {
        $this->get(route('assistance'))->assertRedirect();
    }

    public function test_l_assistant_repond_aux_questions_courantes(): void
    {
        $client = $this->compte(Role::Client);

        $r = $this->actingAs($client)->postJson(route('assistance.envoyer'), ['texte' => 'Comment annuler ma réservation ?'])->assertOk();

        $this->assertCount(2, $r->json('messages'));
        $this->assertSame('assistant', $r->json('messages.1.auteur'));
        $this->assertSame('assistant', $r->json('statut'));
        $this->assertStringNotContainsString('Je n’ai pas de réponse sûre', $r->json('messages.1.texte'));
    }

    public function test_deux_questions_sans_reponse_passent_a_l_equipe(): void
    {
        Notification::fake();
        $admin = $this->compte(Role::Administrateur);
        $client = $this->compte(Role::Client);

        $this->actingAs($client)->postJson(route('assistance.envoyer'), ['texte' => 'xyzzy plouf'])->assertJsonPath('statut', 'assistant');
        $this->actingAs($client)->postJson(route('assistance.envoyer'), ['texte' => 'blorg quux'])->assertJsonPath('statut', 'equipe');

        Notification::assertSentTo($admin, NotificationEquipe::class);
    }

    public function test_le_conseiller_repond_et_la_personne_est_prevenue(): void
    {
        Notification::fake();
        $admin = $this->compte(Role::Administrateur);
        $proprio = $this->compte(Role::Proprietaire);

        $this->actingAs($proprio)->post(route('assistance.conseiller'))->assertRedirect();
        $c = ConversationAssistance::firstOrFail();
        $this->assertSame(ConversationAssistance::EQUIPE, $c->statut);
        $this->assertSame('proprietaire', $c->profil);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin)->get(ConversationResource::getUrl('index'))->assertOk();
        Livewire::test(VoirConversation::class, ['record' => $c->getKey()])
            ->set('reponse', 'Bonjour, votre retrait sera versé demain.')
            ->call('repondre')
            ->assertHasNoErrors();

        Notification::assertSentTo($proprio, ReponseAssistance::class);
        $this->actingAs($proprio)->getJson(route('assistance.messages', ['apres' => 0]))
            ->assertJsonFragment(['auteur' => 'equipe', 'texte' => 'Bonjour, votre retrait sera versé demain.']);
    }

    public function test_un_client_ne_voit_pas_l_administration_de_l_assistance(): void
    {
        $this->actingAs($this->compte(Role::Client))->get('/admin/assistance')->assertForbidden();
    }

    public function test_une_conversation_resolue_en_ouvre_une_nouvelle(): void
    {
        $client = $this->compte(Role::Client);
        $service = app(Assistance::class);
        $c = $service->conversation($client);
        $service->resoudre($c, $this->compte(Role::Administrateur));

        $this->assertNotSame($c->id, $service->conversation($client)->id);
    }

    public function test_l_api_de_l_application(): void
    {
        Sanctum::actingAs($this->compte(Role::Client));

        $this->getJson('/api/v1/assistance')->assertOk()
            ->assertJsonPath('data.statut', 'assistant')
            ->assertJsonCount(1, 'data.messages');

        $this->postJson('/api/v1/assistance/messages', ['texte' => 'Quels moyens de paiement ?'])->assertCreated()
            ->assertJsonCount(2, 'data.messages');

        $this->postJson('/api/v1/assistance/messages', ['texte' => ''])->assertUnprocessable();

        $this->postJson('/api/v1/assistance/conseiller')->assertOk()
            ->assertJsonPath('data.avec_equipe', true);
    }

    /** Membre de l'équipe désigné agent d'assistance ; $enLigne : actif dans l'administration à l'instant. */
    private function agent(string $nom, bool $enLigne = true): User
    {
        $u = tap(User::factory()->create(['name' => $nom]), fn (User $u) => $u->assignRole(Role::Caissiere->value));
        app(\App\Services\AttributionAssistance::class)->designer([...\App\Models\User::where('agent_assistance', true)->pluck('id')->all(), $u->id]);

        $u = $u->fresh();
        $u->forceFill(['vu_admin_le' => $enLigne ? now() : now()->subHour()])->save();

        return $u;
    }

    public function test_la_demande_va_automatiquement_a_l_agent_en_ligne_le_moins_charge(): void
    {
        Notification::fake();
        $admin = $this->compte(Role::Administrateur);
        $occupe = $this->agent('Awa Occupée');
        $libre = $this->agent('Koffi Libre');
        $this->agent('Hors Ligne', enLigne: false);
        // Awa a déjà une conversation en cours
        $autre = $this->compte(Role::Client);
        app(Assistance::class)->conversation($autre)->forceFill(['statut' => ConversationAssistance::EQUIPE, 'agent_id' => $occupe->id])->save();

        $client = $this->compte(Role::Client);
        $r = $this->actingAs($client)->postJson(route('assistance.conseiller'))->assertOk();

        $c = ConversationAssistance::where('user_id', $client->id)->first();
        $this->assertSame($libre->id, $c->agent_id);
        $this->assertNotNull($c->attribuee_le);
        $this->assertStringContainsString('Koffi', $r->json('messages.1.texte'));
        Notification::assertSentTo($libre, NotificationEquipe::class);
        Notification::assertNotSentTo($admin, NotificationEquipe::class);   // seul l'agent attribué est sonné

        // Les messages suivants ne sonnent que l'agent attribué
        $this->actingAs($client)->postJson(route('assistance.envoyer'), ['texte' => 'Vous êtes là ?']);
        Notification::assertNotSentTo($occupe, NotificationEquipe::class);
    }

    public function test_sans_agent_en_ligne_la_demande_attend_le_premier_qui_se_connecte(): void
    {
        Notification::fake();
        $admin = $this->compte(Role::Administrateur);
        $agent = $this->agent('Sena Absente', enLigne: false);
        $client = $this->compte(Role::Client);

        $r = $this->actingAs($client)->postJson(route('assistance.conseiller'))->assertOk();
        $c = ConversationAssistance::where('user_id', $client->id)->first();
        $this->assertNull($c->agent_id);
        $this->assertStringContainsString('Aucun conseiller n’est en ligne', $r->json('messages.1.texte'));
        Notification::assertSentTo($admin, NotificationEquipe::class);

        // L'agent ouvre l'administration : présence enregistrée, la demande lui est attribuée
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($agent)->get(ConversationResource::getUrl('index'))->assertOk();
        $this->assertNotNull($agent->fresh()->vu_admin_le);
        $this->assertSame($agent->id, $c->fresh()->agent_id);
    }

    public function test_un_agent_en_pause_ne_recoit_rien(): void
    {
        $agent = $this->agent('Pause');
        $agent->forceFill(['assistance_disponible' => false])->save();

        $this->actingAs($this->compte(Role::Client))->postJson(route('assistance.conseiller'))->assertOk();

        $this->assertNull(ConversationAssistance::first()->agent_id);
    }

    public function test_l_administrateur_designe_les_agents_et_attribue_a_la_main(): void
    {
        Notification::fake();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $admin = $this->compte(Role::Administrateur);
        $caissiere = tap(User::factory()->create(), fn (User $u) => $u->assignRole(Role::Caissiere->value));
        $client = $this->compte(Role::Client);   // un compte du site ne peut pas être désigné

        $this->actingAs($admin);
        Livewire::test(\App\Filament\Resources\Assistance\Pages\ListConversations::class)
            ->callAction('agents', ['agents' => [$caissiere->id]])
            ->assertHasNoActionErrors();
        // Même en forçant l'identifiant, le service ignore les comptes du site
        app(\App\Services\AttributionAssistance::class)->designer([$caissiere->id, $client->id]);

        $this->assertTrue($caissiere->fresh()->agent_assistance);
        $this->assertTrue($caissiere->fresh()->can('assistance.gerer'));
        $this->assertFalse((bool) $client->fresh()->agent_assistance);

        $c = app(Assistance::class)->conversation($this->compte(Role::Client));
        Livewire::test(VoirConversation::class, ['record' => $c->getKey()])
            ->callAction('attribuer', ['agent_id' => $caissiere->id])
            ->assertHasNoActionErrors();
        $this->assertSame($caissiere->id, $c->fresh()->agent_id);
        Notification::assertSentTo($caissiere, NotificationEquipe::class);

        // Retirée de la liste : elle perd la permission
        Livewire::test(\App\Filament\Resources\Assistance\Pages\ListConversations::class)->callAction('agents', ['agents' => []]);
        $this->assertFalse($caissiere->fresh()->agent_assistance);
        $this->assertFalse($caissiere->fresh()->can('assistance.gerer'));
    }

    public function test_un_agent_prend_une_conversation_en_charge(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $agent = $this->agent('Prend');
        $agent->forceFill(['assistance_disponible' => false])->save();   // pas d'attribution automatique
        $c = app(Assistance::class)->conversation($this->compte(Role::Client));
        $c->forceFill(['statut' => ConversationAssistance::EQUIPE])->save();

        $this->actingAs($agent);
        Livewire::test(VoirConversation::class, ['record' => $c->getKey()])->callAction('prendre')->assertHasNoActionErrors();

        $this->assertSame($agent->id, $c->fresh()->agent_id);
    }

    public function test_le_texte_est_echappe(): void
    {
        $client = $this->compte(Role::Client);
        $this->actingAs($client)->post(route('assistance.envoyer'), ['texte' => '<script>alert(1)</script>']);

        $this->actingAs($client)->get(route('assistance'))->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;', false);
    }
}
