<?php declare(strict_types=1);

namespace App\Database\Fixtures;

use App\Model\Entity\LanguageEntity;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserAutoLoginEntity;
use App\Model\Entity\UserEmailEntity;
use App\Model\Entity\UserEntity;
use App\Model\Entity\UserLoginEntity;
use App\Model\Entity\UserPasswordEntity;
use App\Model\Enum\BuiltInRole;
use App\Model\Enum\LoginMethod;
use DateTimeImmutable;
use Doctrine\Common\DataFixtures\FixtureInterface;
use Doctrine\Common\DataFixtures\OrderedFixtureInterface;
use Doctrine\ORM\EntityNotFoundException;
use Doctrine\Persistence\ObjectManager;
use Nette\DI\Container;
use Nette\Security\Passwords;
use Nette\Utils\Random;
use Nettrine\Fixtures\Fixture\ContainerAwareInterface;

/**
 * DemoUsername / secret: a user with a long history (sign ins, passwords, e-mails, remembered devices), to see the pages of the
 * account and of the administration filled. The addresses are the ones reserved for documentation (RFC 5737, RFC 3849).
 * The times are relative to the load. The tests do not rely on this user.
 */
class DemoUserFixture implements FixtureInterface, OrderedFixtureInterface, ContainerAwareInterface
{
    public const string USERNAME = 'DemoUsername';
    public const int SIGN_INS = 45;

    /** e-mail address => since when; the last one is the current */
    private const array EMAILS = [
        'jana.first@example.org' => '-800 days',
        'jana.work@example.net' => '-560 days',
        'jana.novak@example.org' => '-300 days',
        'jnovakova@example.net' => '-90 days',
        'demo@example.com' => '-12 days',
    ];

    /** since when each password was used; the last one is `secret` */
    private const array PASSWORDS = ['-800 days', '-610 days', '-420 days', '-200 days', '-45 days', '-5 days'];

    /** [address, country, city] */
    private const array PLACES = [
        ['192.0.2.14', 'CZ', 'Praha'],
        ['192.0.2.87', 'CZ', 'Brno'],
        ['198.51.100.23', 'SK', 'Bratislava'],
        ['198.51.100.140', 'DE', 'Berlin'],
        ['203.0.113.9', 'AT', 'Wien'],
        ['2001:db8::17', 'CZ', 'Ostrava'],
    ];

    /** [browser, version, system, User-Agent] */
    private const array CLIENTS = [
        ['Chrome', '140.0.0.0', 'Windows', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36'],
        ['Firefox', '143.0', 'Linux', 'Mozilla/5.0 (X11; Linux x86_64; rv:143.0) Gecko/20100101 Firefox/143.0'],
        [
            'Safari',
            '18.6',
            'iPhone',
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.6 Mobile/15E148 Safari/604.1',
        ],
        [
            'Edge',
            '140.0.0.0',
            'Windows',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36 Edg/140.0.0.0',
        ],
    ];

    private Passwords $passwords;

    public function load(ObjectManager $manager) : void
    {
        $role = $manager->getRepository(RoleEntity::class)->findOneBy(['name' => BuiltInRole::Normal->value]);

        if ($role === null) {
            throw new EntityNotFoundException();
        }

        $user = new UserEntity(new DateTimeImmutable());
        $user->isActive = true;
        $user->language = $manager->getRepository(LanguageEntity::class)->findOneBy(['locale' => 'cs']) ?? throw new EntityNotFoundException();
        $user->name = 'Jana';
        $user->surname = 'Demová';
        $user->username = self::USERNAME;
        $user->email = array_key_last(self::EMAILS);
        $user->password = $this->passwords->hash('secret');
        $user->createdAt = new DateTimeImmutable('-800 days');
        $user->updatedAt = new DateTimeImmutable('-5 days');
        $user->addRoleEntity($role);

        $manager->persist($user);

        $this->addEmails($manager, $user);
        $this->addPasswords($manager, $user);
        $this->addSignIns($manager, $user);
        $this->addDevices($manager, $user);

        $manager->flush();
    }

    public function getOrder() : int
    {
        return 20;
    }

    public function setContainer(Container $container) : void
    {
        $this->passwords = $container->getByType(Passwords::class);
    }

    private function addEmails(ObjectManager $manager, UserEntity $user) : void
    {
        foreach (self::EMAILS as $address => $since) {
            $email = new UserEmailEntity(new DateTimeImmutable());
            $email->user = $user;
            $email->email = $address;
            $email->createdAt = new DateTimeImmutable($since);

            $user->addUserEmailEntity($email);
            $manager->persist($email);
        }
    }

    private function addPasswords(ObjectManager $manager, UserEntity $user) : void
    {
        $last = array_key_last(self::PASSWORDS);

        foreach (self::PASSWORDS as $index => $since) {
            $password = new UserPasswordEntity(new DateTimeImmutable());
            $password->user = $user;
            $password->password = $index === $last ? $user->password : $this->passwords->hash('Old-Password-' . $index);
            $password->createdAt = new DateTimeImmutable($since);

            $user->addUserPasswordEntity($password);
            $manager->persist($password);
        }
    }

    private function addSignIns(ObjectManager $manager, UserEntity $user) : void
    {
        for ($i = 0; $i < self::SIGN_INS; $i++) {
            [$address, $country, $city] = self::PLACES[$i % count(self::PLACES)];
            [$browser, $version, $platform, $userAgent] = self::CLIENTS[$i % count(self::CLIENTS)];

            $login = new UserLoginEntity(new DateTimeImmutable());
            $login->user = $user;
            $login->method = $i % 3 === 0 ? LoginMethod::RememberMe : LoginMethod::Password;
            $login->ipAddress = $address;
            $login->countryCode = $country;
            $login->city = $city;
            $login->browser = $browser;
            $login->browserVersion = $version;
            $login->platform = $platform;
            $login->userAgent = $userAgent;
            // closer together lately: today, then further and further back
            $login->createdAt = new DateTimeImmutable('-' . ($i * $i * 9 + $i * 5 + 2) . ' hours');

            $manager->persist($login);
        }
    }

    private function addDevices(ObjectManager $manager, UserEntity $user) : void
    {
        $sinces = [
            0 => '-2 days',
            2 => '-9 days',
            1 => '-20 days',
        ];

        foreach ($sinces as $client => $since) {
            [$address, $country] = self::PLACES[$client];

            $device = new UserAutoLoginEntity(new DateTimeImmutable());
            $device->user = $user;
            // the token itself is thrown away: nobody can sign in by these records
            $device->seriesHash = hash('sha256', Random::generate(64));
            $device->tokenHash = hash('sha256', Random::generate(64));
            $device->ipAddress = $address;
            $device->countryCode = $country;
            $device->userAgent = self::CLIENTS[$client][0];
            $device->createdAt = new DateTimeImmutable($since);

            $manager->persist($device);
        }
    }
}
