<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreaEscenarioAgricola;
use Tests\TestCase;

/**
 * Un productor no repite el nombre de sus parcelas (sin importar mayúsculas, tildes ni espacios de más).
 * Al editar solo se valida si el nombre cambió.
 */
class NombreParcelaUnicoTest extends TestCase
{
    use CreaEscenarioAgricola;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearEscenarioAgricola();
        Sanctum::actingAs($this->usuarios['Administrador']);

        DB::table('parcelas')->where('id', $this->idParcela)->update(['nombre_referencial' => 'Pampa Jawira', 'codigo_parcela' => 'CAR-01']);
    }

    private function nueva(string $nombre, string $codigo, ?int $idProductor = null): array
    {
        return [
            'id_productor' => $idProductor ?? $this->idProductor, 'codigo_parcela' => $codigo, 'nombre_referencial' => $nombre,
            'latitud' => -16.3, 'longitud' => -68.5, 'superficie_ha' => 0.5, 'sistema_riego' => 'Secano',
        ];
    }

    private function otroProductor(): int
    {
        return DB::table('productores')->insertGetId([
            'id_comunidad' => $this->idComunidad, 'nombre_completo' => 'Otra Persona', 'nombres' => 'Otra', 'apellido_paterno' => 'Persona',
            'carnet_identidad' => '9998887', 'ci_extension' => 'LP', 'activo' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ------------------------------------------------------------------ 1) crear

    public function test_crear_con_un_nombre_repetido_del_mismo_productor_se_rechaza_con_mensaje_claro(): void
    {
        $r = $this->postJson('/api/parcelas', $this->nueva('Pampa Jawira', 'CAR-02'))
            ->assertStatus(422)->assertJsonValidationErrors('nombre_referencial');

        $this->assertSame(
            'Este productor ya tiene una parcela llamada "Pampa Jawira" (CAR-01). Usa otro nombre, por ejemplo "Pampa Jawira 2" o un nombre de referencia del lugar.',
            $r->json('errors.nombre_referencial.0')
        );

        // mayúsculas, tildes y espacios de más no engañan
        foreach (['  pampa   JAWIRA ', 'PÁMPA Jawirá', 'pampa jawira'] as $variante) {
            $this->postJson('/api/parcelas', $this->nueva($variante, 'CAR-03'))->assertStatus(422)->assertJsonValidationErrors('nombre_referencial');
        }
    }

    public function test_crear_con_un_nombre_distinto_o_igual_pero_de_otro_productor_si_se_puede(): void
    {
        $this->postJson('/api/parcelas', $this->nueva('Pampa Jawira 2', 'CAR-02'))->assertCreated();
        $this->postJson('/api/parcelas', $this->nueva('Pampa Jawira', 'OTR-01', $this->otroProductor()))->assertCreated();
    }

    // ------------------------------------------------------------------ 2) editar sin cambiar el nombre

    public function test_las_dos_parcelas_existentes_con_el_mismo_nombre_se_pueden_seguir_editando(): void
    {
        // Situación heredada: dos parcelas del mismo productor llamadas igual.
        $segunda = DB::table('parcelas')->insertGetId([
            'id_productor' => $this->idProductor, 'codigo_parcela' => 'CAR-02', 'nombre_referencial' => 'Pampa Jawira', 'latitud' => -16.3,
            'longitud' => -68.5, 'superficie_ha' => 0.5, 'sistema_riego' => 'Secano', 'estado' => 'Activa', 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Mismo nombre enviado de nuevo (como hace el formulario) o con otras mayúsculas: se acepta.
        $this->putJson("/api/parcelas/{$segunda}", ['nombre_referencial' => 'Pampa Jawira', 'observaciones' => 'Sin cambiar el nombre'])->assertOk();
        $this->putJson("/api/parcelas/{$segunda}", ['nombre_referencial' => 'PAMPA JAWIRA'])->assertOk();
        $this->putJson("/api/parcelas/{$this->idParcela}", ['observaciones' => 'Solo observaciones'])->assertOk();
    }

    // ------------------------------------------------------------------ 3) editar cambiando el nombre

    public function test_al_cambiar_el_nombre_en_una_edicion_si_se_valida(): void
    {
        $otra = DB::table('parcelas')->insertGetId([
            'id_productor' => $this->idProductor, 'codigo_parcela' => 'CAR-02', 'nombre_referencial' => 'Ladera Alta', 'latitud' => -16.3,
            'longitud' => -68.5, 'superficie_ha' => 0.5, 'sistema_riego' => 'Secano', 'estado' => 'Activa', 'created_at' => now(), 'updated_at' => now(),
        ]);

        // cambia a un nombre que ya tiene otra parcela del productor: rechazado
        $r = $this->putJson("/api/parcelas/{$otra}", ['nombre_referencial' => 'pampa jawira'])->assertStatus(422)->assertJsonValidationErrors('nombre_referencial');
        $this->assertStringContainsString('(CAR-01)', $r->json('errors.nombre_referencial.0'));

        // cambia a un nombre libre: aceptado; y conservar el propio nombre con otro formato también
        $this->putJson("/api/parcelas/{$otra}", ['nombre_referencial' => 'Ladera Baja'])->assertOk();
        $this->putJson("/api/parcelas/{$otra}", ['nombre_referencial' => '  ladera   baja '])->assertOk();
    }
}
