<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Storefront\RecordSePayTransfer;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

/**
 * POST /webhooks/sepay. Not behind a user token: SePay proves itself with `Authorization: Apikey <key>`.
 * Without a configured key the endpoint does not exist.
 */
class SePayWebhookController extends Controller
{
    public function __invoke(Request $request, RecordSePayTransfer $record): JsonResponse
    {
        $key = (string) config('storefront.sepay.api_key');
        if ($key === '') {
            throw new NotFoundHttpException;
        }
        if (! hash_equals("Apikey {$key}", (string) $request->header('Authorization'))) {
            throw new UnauthorizedHttpException('Apikey', 'Unauthenticated.');
        }

        $data = $request->validate([
            'id' => ['required', 'integer'],
            'accountNumber' => ['required', 'string', 'max:50'],
            'transferType' => ['required', 'in:in,out'],
            'transferAmount' => ['required', 'integer', 'min:0'],
            'content' => ['nullable', 'string', 'max:2000'],
        ]);

        $result = $data['transferType'] === 'in'
            ? $record->execute((string) $data['id'], $data['accountNumber'], (int) $data['transferAmount'], (string) ($data['content'] ?? ''))
            : 'ignored';

        // Not the API envelope: SePay counts a delivery only when it gets exactly this body.
        return new JsonResponse(['success' => true]);
    }
}
