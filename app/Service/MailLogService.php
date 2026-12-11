<?php declare(strict_types=1);

namespace App\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\MailEntity;
use App\Model\Enum\MailType;
use Psr\Clock\ClockInterface;

/**
 * The only place that records a sent mail: to whom, what kind and when. Never the body (it is private and holds working links).
 *
 * @package App\Service
 */
class MailLogService
{
    public function __construct(
        private readonly ClockInterface         $clock,
        private readonly EntityManagerDecorator $em,
    )
    {
    }

    /**
     * The caller flushes.
     */
    public function log(string $to, MailType $type, string $subject) : void
    {
        $mail = new MailEntity($this->clock->now());
        $mail->emailTo = $to;
        $mail->type = $type;
        $mail->subject = $subject;

        $this->em->persist($mail);
    }
}
