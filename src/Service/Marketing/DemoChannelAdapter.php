<?php
declare(strict_types=1);
namespace App\Service\Marketing;
use App\Entity\ChannelMessage;
final class DemoChannelAdapter implements ChannelAdapter
{
    /** Does not call networks or deliver any message. */
    public function simulate(ChannelMessage $message): string {return 'DEMO_SENT';}
}
