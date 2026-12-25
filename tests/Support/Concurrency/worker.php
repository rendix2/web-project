<?php declare(strict_types=1);

// A worker of the Concurrency suite (tests/Concurrency): ONE action of the application in a process of its own, so that two of them really
// run at the same time against the test database (a test process cannot run two requests side by side). The job comes as JSON on
// the standard input, the answer goes out as one JSON line: {"result": "..."} or {"exception": "class", "message": "..."}.
// Started by Tests\Support\Concurrency\WorkerProcess, never by hand and never against another database than the test one.

use App\Bootstrap;
use App\Core\UsernameAndPasswordAuthenticator;
use App\Database\EntityManagerDecorator;
use App\Model\Entity\RoleEntity;
use App\Model\Entity\UserEntity;
use App\Model\Facade\AccountDeletionFacade;
use App\Model\Facade\AdminUserRoleRemoveFacade;
use App\Model\Facade\AdminUserUpdateFacade;
use App\Model\Facade\PasswordResetRequestFacade;
use App\Model\Facade\RegistrationFacade;
use App\Service\CurrentPasswordCheckService;
use App\UI\Admin\User\Edit\EditUserValues;
use App\UI\Web\User\Registration\RegistrationValues;
use Doctrine\DBAL\Connection;

require __DIR__ . '/../../../vendor/autoload.php';

putenv('APP_TEST_DB=1');

$input = stream_get_contents(STDIN);
$job = json_decode($input === false ? '' : $input, true, 512, JSON_THROW_ON_ERROR);
assert(is_array($job));

// the job comes from a test, the values are scalars
$text = static fn (mixed $value) : string => is_scalar($value) ? (string) $value : '';

try {
    $container = (new Bootstrap())->boot('console')->createContainer();
    $parameters = $container->getByType(Connection::class)->getParams();
    $name = $text($parameters['dbname'] ?? '');

    // the same refusal as bin/create-test-database.php: nothing here may touch another database than the one of the tests
    if (!str_ends_with($name, '_test')) {
        fwrite(STDERR, 'Refusing: the database "' . $name . "\" is not a test database.\n");
        exit(1);
    }

    $em = $container->getByType(EntityManagerDecorator::class);

    // everything is booted: the workers of one test start the action at the same moment
    $startAt = (float) $text($job['startAt'] ?? 0);

    while (microtime(true) < $startAt) {
        usleep(200);
    }

    $action = $text($job['action'] ?? '');
    $userId = (int) $text($job['userId'] ?? 0);
    $result = null;

    if ($action === 'removeAdminRole') {
        $user = $em->find(UserEntity::class, $userId);
        $role = $em->getRepository(RoleEntity::class)->findOneBy(['name' => $text($job['role'] ?? '')]);
        assert($user instanceof UserEntity && $role instanceof RoleEntity);
        $result = $container->getByType(AdminUserRoleRemoveFacade::class)->remove($user, $role)->name;
    } elseif ($action === 'deleteAccount') {
        $user = $em->find(UserEntity::class, $userId);
        assert($user instanceof UserEntity);
        $result = $container->getByType(AccountDeletionFacade::class)->delete($user)->name;
    } elseif ($action === 'deactivate') {
        $user = $em->find(UserEntity::class, $userId);
        assert($user instanceof UserEntity);
        $values = new EditUserValues();
        $values->name = $user->name;
        $values->surname = $user->surname;
        $values->username = $user->username;
        $values->isActive = false;
        $result = $container->getByType(AdminUserUpdateFacade::class)->update($user->uuid->toString(), $values)->name;
    } elseif ($action === 'register') {
        $values = new RegistrationValues();
        $values->name = 'Con';
        $values->surname = 'Current';
        $values->username = $text($job['username'] ?? '');
        $values->email = $text($job['email'] ?? '');
        $values->password = 'Secret-password-123!';
        $values->homepage = '';
        $container->getByType(RegistrationFacade::class)->register($values);
        $result = 'Registered';
    } elseif ($action === 'login') {
        $container->getByType(UsernameAndPasswordAuthenticator::class)->authenticate($text($job['username'] ?? ''), 'Wrong-password-1');
        $result = 'SignedIn';
    } elseif ($action === 'reset') {
        $result = $container->getByType(PasswordResetRequestFacade::class)->request($text($job['email'] ?? ''), '203.0.113.77')->name;
    } elseif ($action === 'currentPassword') {
        $user = $em->find(UserEntity::class, $userId);
        assert($user instanceof UserEntity);
        $result = $container->getByType(CurrentPasswordCheckService::class)->check($user, 'Wrong-password-1')->name;
    } else {
        throw new InvalidArgumentException('Unknown action ' . $action);
    }

    echo json_encode(['result' => $result], JSON_THROW_ON_ERROR), "\n";
} catch (Throwable $exception) {
    echo json_encode(
        [
            'exception' => $exception::class,
            'message' => $exception->getMessage(),
        ],
        JSON_THROW_ON_ERROR,
    ), "\n";
}
