<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockMovementApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->token = $this->user->createToken('test_token')->plainTextToken;
    }

    private function authHeaders(): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->token,
            'Accept' => 'application/json',
        ];
    }

    private function createMaterial(int $stock = 150): Material
    {
        return Material::factory()->create([
            'name' => 'Semen Tiga Roda',
            'category' => 'Semen & Mortar',
            'unit' => 'Sak',
            'price' => 65000,
            'stock' => $stock,
        ]);
    }

    public function test_out_exceeding_stock_returns_422_and_keeps_stock(): void
    {
        $material = $this->createMaterial(150);

        $response = $this->withHeaders($this->authHeaders())
            ->postJson("/api/materials/{$material->id}/stock-movements", [
                'type' => 'out',
                'quantity' => 151,
                'note' => 'Pengambilan melebihi stok gudang',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['quantity']);

        $this->assertSame(150, $material->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_invalid_quantity_or_type_returns_422(): void
    {
        $material = $this->createMaterial(150);

        foreach ([0, -3, 2.5, 'abc'] as $invalidQuantity) {
            $response = $this->withHeaders($this->authHeaders())
                ->postJson("/api/materials/{$material->id}/stock-movements", [
                    'type' => 'in',
                    'quantity' => $invalidQuantity,
                ]);

            $response->assertStatus(422)
                ->assertJsonValidationErrors(['quantity']);
        }

        $invalidTypeResponse = $this->withHeaders($this->authHeaders())
            ->postJson("/api/materials/{$material->id}/stock-movements", [
                'type' => 'adjustment',
                'quantity' => 5,
            ]);

        $invalidTypeResponse->assertStatus(422)
            ->assertJsonValidationErrors(['type']);

        $this->assertSame(150, $material->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_out_to_low_stock_requires_note_of_10_chars(): void
    {
        $material = $this->createMaterial(15);

        // Tanpa note saat stok akhir = 10 (<= 10)
        $withoutNote = $this->withHeaders($this->authHeaders())
            ->postJson("/api/materials/{$material->id}/stock-movements", [
                'type' => 'out',
                'quantity' => 5,
            ]);

        $withoutNote->assertStatus(422)
            ->assertJsonValidationErrors(['note']);
        $this->assertSame(15, $material->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 0);

        // Note terlalu pendek ("habis") saat stok akhir = 10
        $shortNote = $this->withHeaders($this->authHeaders())
            ->postJson("/api/materials/{$material->id}/stock-movements", [
                'type' => 'out',
                'quantity' => 5,
                'note' => 'habis',
            ]);

        $shortNote->assertStatus(422)
            ->assertJsonValidationErrors(['note']);
        $this->assertSame(15, $material->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 0);

        // Note dengan spasi di awal/akhir namun setelah di-trim < 10 karakter
        $paddedShortNote = $this->withHeaders($this->authHeaders())
            ->postJson("/api/materials/{$material->id}/stock-movements", [
                'type' => 'out',
                'quantity' => 5,
                'note' => '   123456789   ',
            ]);

        $paddedShortNote->assertStatus(422)
            ->assertJsonValidationErrors(['note']);
        $this->assertSame(15, $material->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 0);

        // Batas stok akhir = 11 (> 10) tanpa note tetap diperbolehkan
        $aboveThreshold = $this->withHeaders($this->authHeaders())
            ->postJson("/api/materials/{$material->id}/stock-movements", [
                'type' => 'out',
                'quantity' => 4,
            ]);

        $aboveThreshold->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.stock_after', 11)
            ->assertJsonPath('low_stock', false);

        $this->assertSame(11, $material->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_out_to_low_stock_with_valid_note_returns_201_with_low_stock_true(): void
    {
        $material = $this->createMaterial(15);

        $response = $this->withHeaders($this->authHeaders())
            ->postJson("/api/materials/{$material->id}/stock-movements", [
                'type' => 'out',
                'quantity' => 5,
                'note' => 'Dipakai proyek ruko blok C',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.material_id', $material->id)
            ->assertJsonPath('data.user_id', $this->user->id)
            ->assertJsonPath('data.type', 'out')
            ->assertJsonPath('data.quantity', 5)
            ->assertJsonPath('data.stock_after', 10)
            ->assertJsonPath('data.reference_code', null)
            ->assertJsonPath('data.note', 'Dipakai proyek ruko blok C')
            ->assertJsonPath('low_stock', true);

        $this->assertSame(10, $material->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', [
            'material_id' => $material->id,
            'user_id' => $this->user->id,
            'type' => 'out',
            'quantity' => 5,
            'stock_after' => 10,
            'note' => 'Dipakai proyek ruko blok C',
        ]);
    }

    public function test_duplicate_reference_code_returns_422_but_null_is_allowed(): void
    {
        $material = $this->createMaterial(150);

        $first = $this->withHeaders($this->authHeaders())
            ->postJson("/api/materials/{$material->id}/stock-movements", [
                'type' => 'in',
                'quantity' => 10,
                'reference_code' => 'SJ-001',
            ]);

        $first->assertStatus(201)
            ->assertJsonPath('data.reference_code', 'SJ-001')
            ->assertJsonPath('data.stock_after', 160);

        $duplicate = $this->withHeaders($this->authHeaders())
            ->postJson("/api/materials/{$material->id}/stock-movements", [
                'type' => 'in',
                'quantity' => 5,
                'reference_code' => 'SJ-001',
            ]);

        $duplicate->assertStatus(422)
            ->assertJsonValidationErrors(['reference_code']);
        $this->assertSame(160, $material->fresh()->stock);

        $withoutRef = $this->withHeaders($this->authHeaders())
            ->postJson("/api/materials/{$material->id}/stock-movements", [
                'type' => 'in',
                'quantity' => 5,
            ]);

        $withoutRef->assertStatus(201)
            ->assertJsonPath('data.reference_code', null)
            ->assertJsonPath('data.stock_after', 165);

        $nullRef = $this->withHeaders($this->authHeaders())
            ->postJson("/api/materials/{$material->id}/stock-movements", [
                'type' => 'in',
                'quantity' => 5,
                'reference_code' => null,
            ]);

        $nullRef->assertStatus(201)
            ->assertJsonPath('data.reference_code', null)
            ->assertJsonPath('data.stock_after', 170);

        $this->assertSame(170, $material->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 3);
    }

    public function test_in_movement_updates_stock_and_appears_in_history(): void
    {
        $material = $this->createMaterial(150);
        $otherUser = User::factory()->create();

        $firstResponse = $this->withHeaders($this->authHeaders())
            ->postJson("/api/materials/{$material->id}/stock-movements", [
                'type' => 'in',
                'quantity' => 50,
                'reference_code' => 'SJ-100',
                'user_id' => $otherUser->id,
            ]);

        $firstResponse->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.material_id', $material->id)
            ->assertJsonPath('data.user_id', $this->user->id)
            ->assertJsonPath('data.type', 'in')
            ->assertJsonPath('data.quantity', 50)
            ->assertJsonPath('data.stock_after', 200)
            ->assertJsonPath('data.reference_code', 'SJ-100')
            ->assertJsonPath('data.note', null)
            ->assertJsonPath('low_stock', false);

        $this->assertSame(200, $material->fresh()->stock);

        $secondResponse = $this->withHeaders($this->authHeaders())
            ->postJson("/api/materials/{$material->id}/stock-movements", [
                'type' => 'in',
                'quantity' => 25,
            ]);

        $secondResponse->assertStatus(201)
            ->assertJsonPath('data.stock_after', 225);

        $historyResponse = $this->withHeaders($this->authHeaders())
            ->getJson("/api/materials/{$material->id}/stock-movements");

        $historyResponse->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure([
                'status',
                'data' => [
                    '*' => [
                        'id',
                        'material_id',
                        'user_id',
                        'type',
                        'quantity',
                        'stock_after',
                        'reference_code',
                        'note',
                        'created_at',
                    ],
                ],
            ])
            ->assertJsonPath('data.0.quantity', 25)
            ->assertJsonPath('data.0.stock_after', 225)
            ->assertJsonPath('data.1.quantity', 50)
            ->assertJsonPath('data.1.stock_after', 200);
    }

    public function test_requires_token_and_existing_material(): void
    {
        $material = $this->createMaterial(150);

        $this->getJson("/api/materials/{$material->id}/stock-movements")
            ->assertStatus(401);

        $this->postJson("/api/materials/{$material->id}/stock-movements", [
            'type' => 'in',
            'quantity' => 10,
        ])->assertStatus(401);

        $this->withHeaders($this->authHeaders())
            ->getJson('/api/materials/99999/stock-movements')
            ->assertStatus(404)
            ->assertJson([
                'status' => 'error',
                'message' => 'Material not found',
            ]);

        $this->withHeaders($this->authHeaders())
            ->postJson('/api/materials/99999/stock-movements', [
                'type' => 'in',
                'quantity' => 10,
            ])
            ->assertStatus(404)
            ->assertJson([
                'status' => 'error',
                'message' => 'Material not found',
            ]);
    }

    public function test_movements_cannot_be_updated_or_deleted(): void
    {
        $material = $this->createMaterial(150);

        $this->withHeaders($this->authHeaders())
            ->putJson("/api/materials/{$material->id}/stock-movements", [
                'type' => 'in',
                'quantity' => 10,
            ])
            ->assertStatus(405);

        $this->withHeaders($this->authHeaders())
            ->patchJson("/api/materials/{$material->id}/stock-movements", [
                'quantity' => 10,
            ])
            ->assertStatus(405);

        $this->withHeaders($this->authHeaders())
            ->deleteJson("/api/materials/{$material->id}/stock-movements")
            ->assertStatus(405);
    }

    public function test_cannot_delete_material_that_has_movements(): void
    {
        $material = $this->createMaterial(150);

        StockMovement::create([
            'material_id' => $material->id,
            'user_id' => $this->user->id,
            'type' => 'in',
            'quantity' => 10,
            'stock_after' => 160,
            'reference_code' => null,
            'note' => null,
        ]);

        $response = $this->withHeaders($this->authHeaders())
            ->deleteJson("/api/materials/{$material->id}");

        $response->assertStatus(409)
            ->assertJsonPath('status', 'error')
            ->assertJsonStructure(['status', 'message']);

        $this->assertDatabaseHas('materials', [
            'id' => $material->id,
        ]);
        $this->assertDatabaseCount('stock_movements', 1);
    }
}
