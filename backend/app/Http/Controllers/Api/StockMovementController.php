<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Material;
use App\Models\StockMovement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StockMovementController extends Controller
{
    /**
     * Display stock movement history for a material (newest first).
     */
    public function index(string $id): JsonResponse
    {
        $material = Material::find($id);

        if (! $material) {
            return response()->json([
                'status' => 'error',
                'message' => 'Material not found',
            ], 404);
        }

        $movements = $material->stockMovements()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $movements,
        ], 200);
    }

    /**
     * Record a stock movement (in/out) and update material stock atomically.
     */
    public function store(Request $request, string $id): JsonResponse
    {
        if (! Material::whereKey($id)->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Material not found',
            ], 404);
        }

        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in(['in', 'out'])],
            'quantity' => ['required', 'integer', 'min:1'],
            'reference_code' => ['nullable', 'string', 'max:50', 'unique:stock_movements,reference_code'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $movement = DB::transaction(function () use ($id, $validated, $request) {
            $material = Material::lockForUpdate()->find($id);

            if (! $material) {
                return null;
            }

            $currentStock = (int) $material->stock;
            $quantity = (int) $validated['quantity'];
            $type = $validated['type'];
            $note = isset($validated['note']) ? trim($validated['note']) : null;
            if ($note === '') {
                $note = null;
            }

            if ($type === 'out') {
                if ($quantity > $currentStock) {
                    throw ValidationException::withMessages([
                        'quantity' => [
                            "Insufficient stock. Current stock is {$currentStock}, requested {$quantity}.",
                        ],
                    ]);
                }

                $stockAfter = $currentStock - $quantity;

                if ($stockAfter <= StockMovement::LOW_STOCK_THRESHOLD) {
                    $noteLength = $note !== null ? mb_strlen($note) : 0;
                    if ($noteLength < 10) {
                        throw ValidationException::withMessages([
                            'note' => [
                                'A note of at least 10 characters is required when the remaining stock is '
                                . StockMovement::LOW_STOCK_THRESHOLD . ' or below.',
                            ],
                        ]);
                    }
                }
            } else {
                $stockAfter = $currentStock + $quantity;
            }

            $material->stock = $stockAfter;
            $material->save();

            return StockMovement::create([
                'material_id' => $material->id,
                'user_id' => $request->user()->id,
                'type' => $type,
                'quantity' => $quantity,
                'stock_after' => $stockAfter,
                'reference_code' => $validated['reference_code'] ?? null,
                'note' => $note,
            ]);
        });

        if (! $movement) {
            return response()->json([
                'status' => 'error',
                'message' => 'Material not found',
            ], 404);
        }

        $lowStock = $movement->stock_after <= StockMovement::LOW_STOCK_THRESHOLD;

        Log::info('Stock movement recorded successfully', [
            'who' => [
                'user_id' => $request->user()?->id,
                'email'   => $request->user()?->email,
                'ip'      => $request->ip(),
            ],
            'what' => [
                'action'         => 'create_stock_movement',
                'movement_id'    => $movement->id,
                'material_id'    => $movement->material_id,
                'type'           => $movement->type,
                'quantity'       => $movement->quantity,
                'stock_after'    => $movement->stock_after,
                'reference_code' => $movement->reference_code,
                'low_stock'      => $lowStock,
            ],
            'reason' => 'Stock movement validated and persisted with material stock update',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Stock movement recorded successfully',
            'data' => $movement,
            'low_stock' => $lowStock,
        ], 201);
    }
}
