<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Pages\Messagerie;
use App\Models\MessageAssistance;
use App\Models\MessageInterne;
use App\Models\User;
use App\Services\Assistance;
use App\Support\PieceJointe;
use App\Support\Permissions;
use Database\Seeders\RoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class PiecesJointesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Permissions::synchroniser();
        Storage::fake(PieceJointe::DISQUE);
        Notification::fake();
    }

    private function compte(Role $role, string $nom = 'Compte Test'): User
    {
        return tap(User::factory()->create(['name' => $nom]), fn (User $u) => $u->assignRole($role->value));
    }

    public function test_le_client_envoie_un_fichier_seul_sur_le_site_et_l_assistant_propose_un_conseiller(): void
    {
        $client = $this->compte(Role::Client);

        $r = $this->actingAs($client)->postJson(route('assistance.envoyer'), ['fichier' => UploadedFile::fake()->image('facture.jpg')])->assertOk();

        $m = MessageAssistance::where('auteur', MessageAssistance::UTILISATEUR)->firstOrFail();
        $this->assertSame('facture.jpg', $m->fichier_nom);
        Storage::disk(PieceJointe::DISQUE)->assertExists($m->fichier_chemin);
        $this->assertTrue($r->json('messages.0.fichier.image'));
        $this->assertStringContainsString('reçu votre fichier', $r->json('messages.1.texte'));

        // Lien signé : il ouvre l'image ; sans signature, refusé
        $this->get($r->json('messages.0.fichier.url'))->assertOk();
        $this->get(route('fichiers.message', ['espace' => 'assistance', 'message' => $m->id]))->assertForbidden();
    }

    public function test_les_types_dangereux_et_les_fichiers_trop_lourds_sont_refuses(): void
    {
        $client = $this->compte(Role::Client);
        $this->actingAs($client);

        $this->postJson(route('assistance.envoyer'), ['fichier' => UploadedFile::fake()->create('page.html', 2, 'text/html')])->assertJsonValidationErrors('fichier');
        $this->postJson(route('assistance.envoyer'), ['fichier' => UploadedFile::fake()->create('dessin.svg', 2, 'image/svg+xml')])->assertJsonValidationErrors('fichier');
        $this->postJson(route('assistance.envoyer'), ['fichier' => UploadedFile::fake()->create('gros.pdf', PieceJointe::TAILLE_MAX_KO + 1, 'application/pdf')])->assertJsonValidationErrors('fichier');
        $this->postJson(route('assistance.envoyer'), [])->assertJsonValidationErrors('texte');

        $this->assertSame(0, MessageAssistance::where('auteur', MessageAssistance::UTILISATEUR)->count());
    }

    public function test_l_application_envoie_un_pdf_avec_un_texte(): void
    {
        Sanctum::actingAs($this->compte(Role::Client));

        $r = $this->post('/api/v1/assistance/messages', ['texte' => 'Voici mon contrat', 'fichier' => UploadedFile::fake()->create('contrat.pdf', 120, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertCreated();

        $f = $r->json('data.messages.0.fichier');
        $this->assertSame('contrat.pdf', $f['nom']);
        $this->assertFalse($f['image']);
        $this->get($f['url'])->assertOk()->assertHeader('content-disposition');
    }

    public function test_le_conseiller_repond_avec_un_fichier_depuis_l_administration(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $client = $this->compte(Role::Client);
        $admin = $this->compte(Role::Administrateur, 'Nadia Admin');
        $c = app(Assistance::class)->conversation($client);

        $this->actingAs($admin);
        Livewire::test(\App\Filament\Resources\Assistance\Pages\VoirConversation::class, ['record' => $c->id])
            ->set('fichier', UploadedFile::fake()->create('guide.pdf', 50, 'application/pdf'))
            ->call('repondre')
            ->assertHasNoErrors();

        $m = MessageAssistance::where('auteur', MessageAssistance::EQUIPE)->firstOrFail();
        $this->assertSame('guide.pdf', $m->fichier_nom);
        $this->assertSame('', $m->texte);
        Storage::disk(PieceJointe::DISQUE)->assertExists($m->fichier_chemin);
    }

    public function test_messagerie_interne_avec_fichier_et_suppression_du_fichier(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $admin = $this->compte(Role::Administrateur, 'Nadia Admin');
        $caissiere = $this->compte(Role::Caissiere, 'Awa Caisse');

        $this->actingAs($admin);
        Livewire::test(Messagerie::class)
            ->call('ouvrir', $caissiere->id)
            ->set('fichier', UploadedFile::fake()->image('recu.png'))
            ->call('envoyer')
            ->assertHasNoErrors()
            ->assertSee('recu.png');

        $m = MessageInterne::firstOrFail();
        Storage::disk(PieceJointe::DISQUE)->assertExists($m->fichier_chemin);
        $this->get(PieceJointe::lien('messagerie', $m))->assertOk();

        $m->delete();
        Storage::disk(PieceJointe::DISQUE)->assertMissing($m->fichier_chemin);
    }
}
