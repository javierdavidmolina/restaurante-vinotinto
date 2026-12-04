<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HistorialTest extends TestCase
{
    use RefreshDatabase;

    private User $mesero;
    private User $chef;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->mesero = $this->createUser('mesero-historial', 'Mesero');
        $this->chef = $this->createUser('chef-historial', 'Chef');
        $this->createOrder('pedido-abierto', 1, $this->mesero->usuario);
    }

    public function test_admin_date_and_method_filters_include_bogota_day_end_and_sum_registered_payments(): void
    {
        $otherWaiter = $this->createUser('otro-mesero-historial', 'Mesero');
        $this->closeOrder('pedido-cierre-bogota', 2, $this->mesero->usuario, '2026-12-04 01:00:00', [
            ['metodo_pago' => 'efectivo', 'monto' => 6000, 'es_abono' => true, 'usuario' => $this->mesero->usuario],
            ['metodo_pago' => 'tarjeta', 'monto' => 4000, 'es_abono' => false, 'usuario' => $otherWaiter->usuario],
        ]);
        $this->closeOrder('pedido-solo-tarjeta', 3, $otherWaiter->usuario, '2026-12-03 17:00:00', [
            ['metodo_pago' => 'tarjeta', 'monto' => 5000, 'es_abono' => false, 'usuario' => $otherWaiter->usuario],
        ]);

        $admin = $this->createUser('admin-historial', 'Administrador');
        $this->actingAs($admin)
            ->getJson('/api/historial?fecha_desde=2026-12-03&fecha_hasta=2026-12-03&metodo_pago=efectivo')
            ->assertOk()
            ->assertJsonPath('filtros.fechaDesde', '2026-12-03')
            ->assertJsonPath('filtros.fechaHasta', '2026-12-03')
            ->assertJsonPath('resumen.totalVendido', 10000)
            ->assertJsonPath('resumen.cuentasCerradas', 1)
            ->assertJsonPath('resumen.efectivo', 6000)
            ->assertJsonPath('resumen.tarjeta', 4000)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', 'pedido-cierre-bogota')
            ->assertJsonPath('items.0.fechaCierre', '2026-12-04T01:00:00+00:00')
            ->assertJsonPath('items.0.pagos.0.esAbono', true)
            ->assertJsonPath('items.0.items.0.nombre', 'Arepitas de choclo');
    }

    public function test_waiter_sees_accounts_with_their_payments_but_only_their_payments_count_in_summary(): void
    {
        $otherWaiter = $this->createUser('otro-cobrador-historial', 'Mesero');
        $this->closeOrder('pedido-compartido', 2, $otherWaiter->usuario, '2026-12-03 18:00:00', [
            ['metodo_pago' => 'efectivo', 'monto' => 4000, 'es_abono' => true, 'usuario' => $this->mesero->usuario],
            ['metodo_pago' => 'tarjeta', 'monto' => 6000, 'es_abono' => false, 'usuario' => $otherWaiter->usuario],
        ]);
        $this->closeOrder('pedido-ajeno', 3, $otherWaiter->usuario, '2026-12-03 19:00:00', [
            ['metodo_pago' => 'efectivo', 'monto' => 10000, 'es_abono' => false, 'usuario' => $otherWaiter->usuario],
        ]);

        $this->actingAs($this->mesero)
            ->getJson('/api/historial?fecha_desde=2026-12-03&fecha_hasta=2026-12-03')
            ->assertOk()
            ->assertJsonPath('resumen.totalVendido', 4000)
            ->assertJsonPath('resumen.cuentasCerradas', 1)
            ->assertJsonPath('resumen.efectivo', 4000)
            ->assertJsonPath('resumen.tarjeta', 0)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', 'pedido-compartido')
            ->assertJsonPath('items.0.totalPagado', 10000)
            ->assertJsonCount(2, 'items.0.pagos');
    }

    public function test_chef_is_forbidden_and_reversed_date_range_is_rejected(): void
    {
        $this->actingAs($this->chef)->getJson('/api/historial')->assertForbidden();

        $admin = $this->createUser('admin-filtros-historial', 'Administrador');
        $this->actingAs($admin)
            ->getJson('/api/historial?fecha_desde=2026-12-04&fecha_hasta=2026-12-03')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fecha_hasta');
    }

    public function test_admin_dashboard_reports_sales_closed_today_in_bogota_time(): void
    {
        $localToday = CarbonImmutable::now('America/Bogota');
        $closedAt = $localToday->setTime(20, 0)->setTimezone('UTC')->toDateTimeString();
        $this->closeOrder('pedido-venta-dia', 2, $this->mesero->usuario, $closedAt, [
            ['metodo_pago' => 'efectivo', 'monto' => 10000, 'es_abono' => false, 'usuario' => $this->mesero->usuario],
        ]);
        $admin = $this->createUser('admin-ventas-dia', 'Administrador');

        $this->actingAs($admin)
            ->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('ventasDelDia', 10000);

        $this->actingAs($this->mesero)
            ->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('ventasDelDia', null);
    }

    private function closeOrder(string $id, int $number, string $owner, string $closedAt, array $payments): void
    {
        $this->createOrder($id, $number, $owner);
        DB::table('Pedido')->where('id_pedido', $id)->update([
            'estado_cuenta' => 'cerrada',
            'descuento' => 0,
            'fecha_cierre' => $closedAt,
        ]);

        foreach ($payments as $payment) {
            DB::table('Pago')->insert([
                'id_pedido' => $id,
                'metodo_pago' => $payment['metodo_pago'],
                'monto' => $payment['monto'],
                'es_abono' => $payment['es_abono'],
                'fecha_pago' => $closedAt,
                'usuario' => $payment['usuario'],
            ]);
        }
    }

    private function createUser(string $username, string $role): User
    {
        return User::create([
            'usuario' => $username,
            'id_rol' => DB::table('Rol')->where('nombre', $role)->value('id_rol'),
            'nombre' => ucfirst($username),
            'password_hash' => Hash::make('contrasena-segura'),
            'activo' => true,
        ]);
    }

    private function createOrder(string $id, int $number, string $username): void
    {
        DB::table('Pedido')->insert([
            'id_pedido' => $id,
            'numero' => $number,
            'mesa' => $number,
            'usuario' => $username,
            'estado' => 'En cocina',
            'hora_entrada' => now(),
            'total' => 10000,
        ]);
        DB::table('Detalle_Pedido')->insert([
            'id_pedido' => $id,
            'plato_id' => 'arepa-choclo',
            'nombre_plato' => 'Arepitas de choclo',
            'categoria' => 'Entradas',
            'cantidad' => 1,
            'precio_unitario' => 10000,
        ]);
    }
}
