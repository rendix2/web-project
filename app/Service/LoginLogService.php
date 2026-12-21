<?php declare(strict_types=1);

namespace App\Service;

use App\Database\EntityManagerDecorator;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserLoginEntity;
use App\Model\Enum\LoginMethod;
use donatj\UserAgent\UserAgentParser;
use Nette\Http\IRequest;
use Nette\Utils\Strings;
use Psr\Clock\ClockInterface;
use Throwable;
use Tracy\ILogger;

/**
 * Records every successful sign in: from where (IP address, country, city), with what (browser, system) and how.
 *
 * @package App\Service
 */
class LoginLogService
{
    public function __construct(
        private readonly EntityManagerDecorator $em,
        private readonly IRequest               $request,
        private readonly GeoIpService           $geoIp,
        private readonly ILogger                $logger,
        private readonly ClockInterface         $clock,
    )
    {
    }

    /**
     * Never stops the sign in: a record that cannot be saved is only logged.
     */
    public function record(int $userId, LoginMethod $method) : void
    {
        try {
            $user = $this->em->getRepository(UserEntity::class)->find($userId);

            if ($user === null) {
                return;
            }

            $login = new UserLoginEntity($this->clock->now());
            $login->user = $user;
            $login->method = $method;
            $ip = $this->request->getRemoteAddress();
            // the column is `inet`: a request without a remote address is stored as the unspecified one
            $login->ipAddress = $ip ?? '0.0.0.0';

            if ($ip !== null) {
                $place = $this->geoIp->getInfo($ip);
                $login->countryCode = $place['country'];
                $login->city = $place['city'];
            }

            $this->describeClient($login);

            $this->em->persist($login);
            $this->em->flush();
        } catch (Throwable $exception) {
            $this->logger->log($exception, ILogger::EXCEPTION);
        }
    }

    private function describeClient(UserLoginEntity $login) : void
    {
        $header = $this->request->getHeader('User-Agent');

        if ($header === null || $header === '') {
            return;
        }

        // the header is whatever the client sends: cut to the columns
        $agent = new UserAgentParser()->parse($header);
        $login->userAgent = Strings::substring($header, 0, 1024);
        $login->browser = $this->cut($agent->browser());
        $login->browserVersion = $this->cut($agent->browserVersion());
        $login->platform = $this->cut($agent->platform());
    }

    private function cut(?string $value) : ?string
    {
        return $value === null ? null : Strings::substring($value, 0, 64);
    }
}
