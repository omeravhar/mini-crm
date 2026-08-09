<?php

namespace App\Http\Controllers;

use App\Exceptions\ProtectedEngineException;
use App\Services\ProtectedEngineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

class ProtectedEngineTestController extends Controller
{
    public function __invoke(Request $request, ProtectedEngineService $protectedEngine): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['nullable', 'string'],
            'payload' => ['nullable', 'array'],
        ]);

        $action = (string) ($validated['action'] ?? 'calculate_order_price');
        $payload = $validated['payload'] ?? $this->defaultPayload($action);

        try {
            return response()->json($protectedEngine->run($action, $payload));
        } catch (ProtectedEngineException $exception) {
            return response()->json([
                'success' => false,
                'error' => $exception->getMessage(),
                'code' => $exception->engineCode(),
            ], 422);
        } catch (RuntimeException $exception) {
            return response()->json([
                'success' => false,
                'error' => $exception->getMessage(),
            ], 500);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'error' => 'Protected engine request failed.',
            ], 500);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultPayload(string $action): array
    {
        if ($action !== 'calculate_order_price') {
            return [];
        }

        return [
            'customer_type' => 'gold',
            'items' => [
                [
                    'sku' => 'A100',
                    'qty' => 2,
                    'unit_price' => 50,
                ],
                [
                    'sku' => 'B200',
                    'qty' => 1,
                    'unit_price' => 120,
                ],
            ],
        ];
    }
}
