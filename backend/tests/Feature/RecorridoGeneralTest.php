<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreaEscenarioAgricola;
use Tests\TestCase;

/** Revisión final: ids no numéricos en la URL dan 404 y no un error 500. */
class RecorridoGeneralTest extends TestCase
{
    use CreaEscenarioAgricola;
    use RefreshDatabase;

    public function test_un_id_que_no_es_numero_da_404(): void
    {
        $this->crearEscenarioAgricola();
        Sanctum::actingAs($this->usuarios['Superadmin']);

        $this->patchJson('/api/inspecciones/undefined/estado', ['estado' => 'En_proceso'])->assertNotFound();
        $this->getJson('/api/alertas/abc')->assertNotFound();
        $this->getJson('/api/parcelas/null')->assertNotFound();
        $this->getJson('/api/ventas/x1')->assertNotFound();

        // Las rutas fijas y los ids numéricos siguen funcionando.
        $this->getJson('/api/inspecciones/resumen')->assertOk();
        $this->getJson('/api/inspecciones/'.$this->idInspeccion)->assertOk();
    }
}
