<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreaEscenarioAgricola;
use Tests\TestCase;

/** B11: resumen de usuarios, marca de rostro sin exponer el descriptor y acciones del propio perfil. */
class UsuariosPerfilB11Test extends TestCase
{
    use CreaEscenarioAgricola;
    use RefreshDatabase;

    private const FOTO = 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQ==';

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEscenarioAgricola();
    }

    private function descriptor(float $v = 0.1): array
    {
        return array_fill(0, 128, $v);
    }

    public function test_resumen_y_marca_de_rostro(): void
    {
        $this->usuarios['Técnico']->update(['face_descriptor' => $this->descriptor()]);

        Sanctum::actingAs($this->usuarios['Administrador']);
        $r = $this->getJson('/api/users/resumen')->assertOk()->json();

        $activos = \App\Models\User::where('activo', true)->count();
        $this->assertSame($activos, $r['activos']);
        $this->assertSame($activos - 1, $r['sin_rostro']);
        $this->assertSame($activos, array_sum(array_column($r['por_rol'], 'total')));

        $lista = $this->getJson('/api/users?per_page=50')->assertOk()->json('data');
        $tecnico = collect($lista)->firstWhere('id', $this->usuarios['Técnico']->id);
        $this->assertTrue((bool) $tecnico['tiene_rostro']);
        $this->assertArrayNotHasKey('face_descriptor', $tecnico);

        $sin = $this->getJson('/api/users?per_page=50&rostro=sin')->assertOk()->json('data');
        $this->assertNotContains($this->usuarios['Técnico']->id, array_column($sin, 'id'));
    }

    public function test_resumen_solo_para_quien_gestiona_usuarios(): void
    {
        foreach (['Técnico', 'Comercial', 'Agricultor'] as $rol) {
            Sanctum::actingAs($this->usuarios[$rol]);
            $this->getJson('/api/users/resumen')->assertForbidden();
        }
    }

    public function test_cambiar_la_propia_contrasena(): void
    {
        $u = $this->usuarios['Técnico'];
        $u->update(['password' => 'Actual123*']);
        Sanctum::actingAs($u);

        $this->putJson('/api/profile/contrasena', ['password_actual' => 'Mala123*', 'password' => 'Nueva123*', 'password_confirmation' => 'Nueva123*'])
            ->assertStatus(422)->assertJsonValidationErrors('password_actual');
        $this->putJson('/api/profile/contrasena', ['password_actual' => 'Actual123*', 'password' => 'debil', 'password_confirmation' => 'debil'])
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->putJson('/api/profile/contrasena', ['password_actual' => 'Actual123*', 'password' => 'Nueva123*', 'password_confirmation' => 'Otra123*'])
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->putJson('/api/profile/contrasena', ['password_actual' => 'Actual123*', 'password' => 'Actual123*', 'password_confirmation' => 'Actual123*'])
            ->assertStatus(422)->assertJsonValidationErrors('password');

        $this->putJson('/api/profile/contrasena', ['password_actual' => 'Actual123*', 'password' => 'Nueva123*', 'password_confirmation' => 'Nueva123*'])->assertOk();
        $this->assertTrue(Hash::check('Nueva123*', $u->fresh()->password));
    }

    public function test_registrar_el_propio_rostro(): void
    {
        $u = $this->usuarios['Agricultor'];
        Sanctum::actingAs($u);

        $this->putJson('/api/profile/rostro', ['descriptor' => array_fill(0, 10, 0.1), 'foto' => self::FOTO])
            ->assertStatus(422)->assertJsonValidationErrors('descriptor');
        $this->putJson('/api/profile/rostro', ['descriptor' => $this->descriptor(), 'foto' => 'no-es-imagen'])
            ->assertStatus(422)->assertJsonValidationErrors('foto');
        $this->putJson('/api/profile/rostro', ['descriptor' => $this->descriptor(9), 'foto' => self::FOTO])
            ->assertStatus(422);

        $r = $this->putJson('/api/profile/rostro', ['descriptor' => $this->descriptor(), 'foto' => self::FOTO])->assertOk()->json();
        $this->assertSame('Rostro registrado. Ya puedes iniciar sesión con tu rostro.', $r['message']);
        $this->assertCount(128, $u->fresh()->face_descriptor);

        $this->putJson('/api/profile/rostro', ['descriptor' => $this->descriptor(0.2), 'foto' => self::FOTO])->assertOk()->assertJson(['message' => 'Rostro actualizado.']);
        $this->getJson('/api/profile')->assertOk()->assertJson(['tiene_rostro' => true])->assertJsonMissingPath('face_descriptor');
    }
}
