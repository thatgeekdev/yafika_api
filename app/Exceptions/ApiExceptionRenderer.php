<?php

namespace App\Exceptions;

use App\Http\Middleware\AssignRequestId;
use App\Http\Responses\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

/**
 * Turns every exception raised while serving the API into the standard error
 * envelope. Unexpected errors never expose their message or stack trace unless
 * APP_DEBUG is on (local development only).
 */
class ApiExceptionRenderer
{
    public function render(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api', 'api/*')) {
            return null;
        }

        $requestId = AssignRequestId::idFor($request);

        return match (true) {
            $e instanceof ApiException => ApiResponse::error(
                $e->errorCode, $e->getMessage(), $e->status, $e->details, $requestId,
            ),

            $e instanceof ValidationException => ApiResponse::error(
                'validation_failed',
                'Os dados enviados não são válidos.',
                422,
                ['fields' => $e->errors()],
                $requestId,
            ),

            $e instanceof AuthenticationException => ApiResponse::error(
                'unauthenticated', 'É necessário iniciar sessão.', 401, requestId: $requestId,
            ),

            $e instanceof AuthorizationException, $e instanceof AccessDeniedHttpException => ApiResponse::error(
                'forbidden', 'Não tem permissão para realizar esta acção.', 403, requestId: $requestId,
            ),

            $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => ApiResponse::error(
                'not_found', 'O recurso pedido não existe.', 404, requestId: $requestId,
            ),

            $e instanceof MethodNotAllowedHttpException => ApiResponse::error(
                'method_not_allowed', 'Método HTTP não suportado neste endereço.', 405,
                requestId: $requestId, headers: $e->getHeaders(),
            ),

            $e instanceof TooManyRequestsHttpException => ApiResponse::error(
                'too_many_requests', 'Demasiados pedidos. Tente novamente dentro de instantes.', 429,
                requestId: $requestId, headers: $e->getHeaders(),
            ),

            $e instanceof HttpExceptionInterface => $this->fromHttpException($e, $requestId),

            default => ApiResponse::error(
                'server_error',
                $this->genericMessage(),
                500,
                $this->debugDetails($e),
                $requestId,
            ),
        };
    }

    /**
     * abort(403), abort(404)... raise plain HttpExceptions: map them by status
     * so the client always gets the same code for the same situation.
     */
    private function fromHttpException(HttpExceptionInterface $e, ?string $requestId): JsonResponse
    {
        $status = $e->getStatusCode();

        [$code, $message] = match ($status) {
            401 => ['unauthenticated', 'É necessário iniciar sessão.'],
            403 => ['forbidden', 'Não tem permissão para realizar esta acção.'],
            404 => ['not_found', 'O recurso pedido não existe.'],
            409 => ['conflict', 'O pedido entra em conflito com o estado actual do recurso.'],
            503 => ['service_unavailable', 'Serviço temporariamente indisponível. Tente novamente mais tarde.'],
            default => $status >= 500
                ? ['server_error', $this->genericMessage()]
                : ['http_error', $e->getMessage() !== '' ? $e->getMessage() : 'Pedido inválido.'],
        };

        return ApiResponse::error($code, $message, $status, requestId: $requestId, headers: $e->getHeaders());
    }

    private function genericMessage(): string
    {
        return 'Ocorreu um erro inesperado. Tente novamente mais tarde.';
    }

    /**
     * @return array<string, mixed>
     */
    private function debugDetails(Throwable $e): array
    {
        if (! config('app.debug')) {
            return [];
        }

        return ['debug' => [
            'exception' => $e::class,
            'message' => $e->getMessage(),
            'file' => $e->getFile().':'.$e->getLine(),
        ]];
    }
}
