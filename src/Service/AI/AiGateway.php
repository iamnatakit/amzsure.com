<?php
declare(strict_types=1);
namespace App\Service\AI;
interface AiGateway {public function respond(string $intent): string;}
