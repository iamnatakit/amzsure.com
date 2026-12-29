<?php
declare(strict_types=1);
namespace App\Service\Marketing;
use App\Entity\ChannelMessage;
interface ChannelAdapter {public function simulate(ChannelMessage $message): string;}
