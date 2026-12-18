<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Security;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Slim\Psr7\Response as SlimResponse;

class AuthMiddleware
{
    public function __invoke(Request $request, RequestHandler $handler): Response
    {
        $authHeader = $request->getHeaderLine('Authorization');
        if (!str_starts_with($authHeader, 'Bearer ')) {
            return $this->unauthorized('Missing or invalid Authorization header.');
        }

        $token = substr($authHeader, 7);
        $decoded = Security::verifyJwt($token);

        if ($decoded === null) {
            return $this->unauthorized('Invalid or expired token.');
        }

        $request = $request
            ->withAttribute('user_id', (int) ($decoded->sub ?? 0))
            ->withAttribute('user_role', (string) ($decoded->role ?? 'customer'));

        return $handler->handle($request);
    }

    private function unauthorized(string $message): Response
    {
        $response = new SlimResponse();
        $response->getBody()->write(json_encode(['error' => $message]));
        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(401);
    }
}