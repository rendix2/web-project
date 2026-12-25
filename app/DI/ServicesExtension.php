<?php declare(strict_types=1);

namespace App\DI;

use App\ConsoleModule\Commands\CleanupCommand;
use App\ConsoleModule\Commands\CreateAdminCommand;
use App\ConsoleModule\Commands\CreateDatabaseCommand;
use App\ConsoleModule\Commands\InfoCommand;
use App\Core\AccessAuthorizator;
use App\Core\AutoLoginService;
use App\Core\AutoLoginTokenService;
use App\Core\DevelopmentMode;
use App\Core\IdentityFactory;
use App\Core\MailTemplateDirectories;
use App\Core\PresenterAccessService;
use App\Core\SessionIdentityService;
use App\Core\SignedInUser;
use App\Core\Translation\UserLocaleService;
use App\Database\AttemptLock;
use App\Forms\EmailFormControlFactory;
use App\Forms\Mapper\RoleFormMapper;
use App\Forms\Mapper\UserFormMapper;
use App\Forms\Mapper\UserInlineFormMapper;
use App\Forms\Mapper\UserProfileFormMapper;
use App\Forms\PasswordFormControlFactory;
use App\Forms\UsernameFormControlFactory;
use App\Latte\TimeAgoFilter;
use App\Model\Facade\AccountDeletionFacade;
use App\Model\Facade\ActivationFacade;
use App\Model\Facade\AdministratorCreateFacade;
use App\Model\Facade\AdminRoleCreateFacade;
use App\Model\Facade\AdminRoleDeleteFacade;
use App\Model\Facade\AdminRoleRenameFacade;
use App\Model\Facade\AdminUserCreateFacade;
use App\Model\Facade\AdminUserEmailFacade;
use App\Model\Facade\AdminUserPasswordFacade;
use App\Model\Facade\AdminUserRoleAddFacade;
use App\Model\Facade\AdminUserRoleRemoveFacade;
use App\Model\Facade\AdminUserUpdateFacade;
use App\Model\Facade\CleanupFacade;
use App\Model\Facade\PasswordChangeFacade;
use App\Model\Facade\PasswordResetFacade;
use App\Model\Facade\PasswordResetRequestFacade;
use App\Model\Facade\RegistrationFacade;
use App\Model\Facade\SignedInDevicesFacade;
use App\Model\Facade\UserProfileUpdateFacade;
use App\Model\Rule\AccountDeletionRule;
use App\Model\Rule\AttemptLimitRule;
use App\Model\Rule\AutoLoginRule;
use App\Model\Rule\AutoLoginTokenRule;
use App\Model\Rule\CurrentPasswordRule;
use App\Model\Rule\DeviceRule;
use App\Model\Rule\EmailChangeRule;
use App\Model\Rule\ExpiryRule;
use App\Model\Rule\GeoIpRule;
use App\Model\Rule\GridRowAccessRule;
use App\Model\Rule\IpAddressRule;
use App\Model\Rule\LanguageRemovalRule;
use App\Model\Rule\LastAdministratorRule;
use App\Model\Rule\LinkStateRule;
use App\Model\Rule\LoginAttemptRule;
use App\Model\Rule\LoginRule;
use App\Model\Rule\OwnAccountRule;
use App\Model\Rule\PasswordHashRule;
use App\Model\Rule\PasswordRequestAttemptRule;
use App\Model\Rule\PresenterAccessRule;
use App\Model\Rule\ProtectedRoleRule;
use App\Model\Rule\RecordIdRule;
use App\Model\Rule\ResendActivationRule;
use App\Model\Rule\RetentionRule;
use App\Model\Rule\RowIdRule;
use App\Model\Rule\SessionRule;
use App\Service\AccountUseService;
use App\Service\BrowserNameService;
use App\Service\CurrentPasswordCheckService;
use App\Service\DefaultLanguageService;
use App\Service\FormAttemptService;
use App\Service\GeoIpService;
use App\Service\LastAdministratorService;
use App\Service\LinkTokenService;
use App\Service\LoginLogService;
use App\Service\MailLogService;
use App\Service\PasswordChangedMailService;
use App\Service\PasswordResetMailService;
use App\Service\PendingRequestsService;
use App\Service\RegistrationMailService;
use App\Service\RoleLookupService;
use App\Service\SystemClock;
use App\Service\UserEmailChangeService;
use App\Service\UserLoginAttemptCheckService;
use App\Service\UserLookupService;
use App\Service\UserPasswordRequestAttemptCheckService;
use App\Service\UserPasswordService;
use App\UI\Admin\LoginHistory\List\LoginHistoryGrid;
use App\UI\Admin\Role\List\RoleDataGrid;
use App\UI\Admin\User\Edit\EmailDataGridFactory;
use App\UI\Admin\User\Edit\LoginGridFactory;
use App\UI\Admin\User\Edit\OwnPasswordConfirmation;
use App\UI\Admin\User\Edit\PasswordHistoryGridFactory;
use App\UI\Admin\User\Edit\RoleDataGridFactory as UserRoleDataGridFactory;
use App\UI\Admin\User\Edit\UserDetailsControlFactory;
use App\UI\Admin\User\Edit\UserEmailControlFactory;
use App\UI\Admin\User\Edit\UserPasswordControlFactory;
use App\UI\Admin\User\List\UserDataGrid;
use App\UI\Grid\GridTimeFormatter;
use App\UI\TemplateVariablesService;
use Contributte\FormsBootstrap\BootstrapForm;
use Contributte\FormsBootstrap\Enums\BootstrapVersion;
use Doctrine\ORM\Tools\Console\Command\ClearCache\QueryCommand;
use Nette\Application\LinkGenerator;
use Nette\DI\CompilerExtension;
use Nette\DI\Definitions\FactoryDefinition;
use Nette\DI\Definitions\ServiceDefinition;
use Nette\Forms\Controls\SelectBox;
use Nette\Forms\Form;
use Nette\Forms\Validator;
use Nette\Http\Url;
use Nette\InvalidStateException;
use Nette\PhpGenerator\ClassType;
use Nette\PhpGenerator\Literal;
use Psr\Clock\ClockInterface;

class ServicesExtension extends CompilerExtension
{
    public function loadConfiguration() : void
    {
        // first: without a usable address the application does not start at all
        $this->registerMailLinkGenerator();

        $this->registerCommands();

        $this->registerServices();
    }

    /**
     * The forms render Bootstrap 5 markup (the library renders Bootstrap 4 otherwise). A global setting of the library, set once
     * when a container starts - of the web, the console and the tests alike.
     */
    public function afterCompile(ClassType $class) : void
    {
        $class->getMethod('initialize')
            ->addBody('?::switchBootstrapVersion(?);', [new Literal('\\' . BootstrapForm::class), BootstrapVersion::V5])
            // the built-in English messages a field has without a message of its own: of a required field (the quick edit of the grids) and of
            // a select that got a value it does not offer (a forged request, a filter of a datagrid): keys, translated like every other text
            ->addBody(
                '?::$messages[?] = ?;',
                [new Literal('\\' . Validator::class), new Literal('\\' . Form::class . '::Filled'), 'forms.error.required']
            )
            ->addBody(
                '?::$messages[?] = ?;',
                [new Literal('\\' . Validator::class), new Literal('\\' . SelectBox::class . '::Valid'), 'forms.error.selectValid']
            );
    }

    /**
     * The links of the mails never follow the address of the request (its `Host` header is the sender's to choose): config/ext/mailing.neon
     * gives the mail templates this generator, built over `env.url`.
     */
    private function registerMailLinkGenerator() : void
    {
        $builder = $this->getContainerBuilder();

        $env = $builder->parameters['env'] ?? null;
        $url = is_array($env) ? ($env['url'] ?? null) : null;

        // not Validators::isUrl(): it refuses a long host name without a dot (the test web server of docker-compose.yml)
        $address = is_string($url) ? new Url($url) : null;
        $schemes = ['http', 'https'];

        if ($address === null || !in_array($address->getScheme(), $schemes, true) || $address->getHost() === '') {
            throw new InvalidStateException('The parameter env.url has to be the public address of the application, e.g. https://example.com');
        }

        $builder->addDefinition($this->prefix('MailLinkGenerator'))
            ->setType(LinkGenerator::class)
            ->setCreator('@Nette\Application\LinkGenerator::withReferenceUrl', [rtrim($address->getAbsoluteUrl(), '/') . '/'])
            ->setAutowired(false);
    }

    private function registerCommands() : void
    {
        $builder = $this->getContainerBuilder();

        $database = $builder->parameters['database'] ?? null;
        assert(is_array($database) && is_array($database['default'] ?? null));

        $builder->addDefinition($this->prefix('CreateAdminCommand'), new ServiceDefinition()->setType(CreateAdminCommand::class));
        $builder->addDefinition($this->prefix('CleanupCommand'), new ServiceDefinition()->setType(CleanupCommand::class));
        $builder->addDefinition($this->prefix('InfoCommand'), new ServiceDefinition()->setType(InfoCommand::class));
        $builder->addDefinition(
            $this->prefix('CreateDatabaseCommand'),
            new ServiceDefinition()->setType(CreateDatabaseCommand::class)->setArguments([$database['default']])
        );
        // Nettrine registers only orm:clear-cache:metadata; `make migrate` clears the query cache too
        $builder->addDefinition(
            $this->prefix('ClearQueryCacheCommand'),
            new ServiceDefinition()->setType(QueryCommand::class)
                ->addTag('console.command', 'orm:clear-cache:query')
                ->setAutowired(false),
        );
    }

    private function registerServices() : void
    {
        $builder = $this->getContainerBuilder();

        // the signed in user: the typed id and entity (never the mixed getId())
        $builder->addDefinition($this->prefix('OwnPasswordConfirmation'), new ServiceDefinition()->setType(OwnPasswordConfirmation::class));
        $builder->addDefinition($this->prefix('AccountUseService'), new ServiceDefinition()->setType(AccountUseService::class));
        $builder->addDefinition($this->prefix('AdministratorCreateFacade'), new ServiceDefinition()->setType(AdministratorCreateFacade::class));
        $builder->addDefinition($this->prefix('AttemptLock'), new ServiceDefinition()->setType(AttemptLock::class));
        $builder->addDefinition($this->prefix('SignedInUser'), new ServiceDefinition()->setType(SignedInUser::class));
        $builder->addDefinition($this->prefix('LoginAttemptCheckService'), new ServiceDefinition()->setType(UserLoginAttemptCheckService::class));

        // there is no `search:`: every service of the application gets its own line here
        $builder->addDefinition(
            $this->prefix('MailTemplateDirectories'),
            new ServiceDefinition()->setType(MailTemplateDirectories::class)
                ->setArguments(
                    [
                        $builder->parameters['registrationMailDir'],
                        $builder->parameters['changeEmailMailDir'],
                        $builder->parameters['forgetPasswordMailDir'],
                        $builder->parameters['changePasswordMailDir'],
                    ],
                ),
        );
        $builder->addDefinition($this->prefix('PresenterAccessService'), new ServiceDefinition()->setType(PresenterAccessService::class));
        $builder->addDefinition($this->prefix('SessionIdentityService'), new ServiceDefinition()->setType(SessionIdentityService::class));
        $builder->addDefinition($this->prefix('TemplateVariablesService'), new ServiceDefinition()->setType(TemplateVariablesService::class));
        $builder->addDefinition($this->prefix('UserPasswordService'), new ServiceDefinition()->setType(UserPasswordService::class));
        $builder->addDefinition($this->prefix('PasswordChangeFacade'), new ServiceDefinition()->setType(PasswordChangeFacade::class));
        $builder->addDefinition($this->prefix('SignedInDevicesFacade'), new ServiceDefinition()->setType(SignedInDevicesFacade::class));
        $builder->addDefinition($this->prefix('AccessAuthorizator'), new ServiceDefinition()->setType(AccessAuthorizator::class));
        $builder->addDefinition($this->prefix('AccountDeletionFacade'), new ServiceDefinition()->setType(AccountDeletionFacade::class));
        $builder->addDefinition($this->prefix('CleanupFacade'), new ServiceDefinition()->setType(CleanupFacade::class));
        $builder->addDefinition($this->prefix('PasswordResetFacade'), new ServiceDefinition()->setType(PasswordResetFacade::class));
        $builder->addDefinition($this->prefix('LinkTokenService'), new ServiceDefinition()->setType(LinkTokenService::class));
        $builder->addDefinition($this->prefix('PendingRequestsService'), new ServiceDefinition()->setType(PendingRequestsService::class));
        $builder->addDefinition($this->prefix('MailLogService'), new ServiceDefinition()->setType(MailLogService::class));
        $builder->addDefinition($this->prefix('LoginLogService'), new ServiceDefinition()->setType(LoginLogService::class));
        $builder->addDefinition($this->prefix('LoginHistoryGrid'), new ServiceDefinition()->setType(LoginHistoryGrid::class));
        $builder->addDefinition($this->prefix('UserLookupService'), new ServiceDefinition()->setType(UserLookupService::class));
        $builder->addDefinition($this->prefix('RegistrationMailService'), new ServiceDefinition()->setType(RegistrationMailService::class));
        $builder->addDefinition($this->prefix('RecordIdRule'), new ServiceDefinition()->setType(RecordIdRule::class));
        // typed by the interface: a test puts a FixedClock in its place (Integration/SystemClockCest)
        $builder->addDefinition($this->prefix('SystemClock'), new ServiceDefinition()->setType(ClockInterface::class)->setFactory(SystemClock::class));
        $builder->addDefinition($this->prefix('RowIdRule'), new ServiceDefinition()->setType(RowIdRule::class));
        $builder->addDefinition($this->prefix('GridRowAccessRule'), new ServiceDefinition()->setType(GridRowAccessRule::class));
        $builder->addDefinition($this->prefix('OwnAccountRule'), new ServiceDefinition()->setType(OwnAccountRule::class));
        $builder->addDefinition($this->prefix('DeviceRule'), new ServiceDefinition()->setType(DeviceRule::class));
        $builder->addDefinition($this->prefix('ExpiryRule'), new ServiceDefinition()->setType(ExpiryRule::class));
        $builder->addDefinition($this->prefix('LastAdministratorRule'), new ServiceDefinition()->setType(LastAdministratorRule::class));
        $builder->addDefinition($this->prefix('AttemptLimitRule'), new ServiceDefinition()->setType(AttemptLimitRule::class));
        $builder->addDefinition($this->prefix('IpAddressRule'), new ServiceDefinition()->setType(IpAddressRule::class));
        $builder->addDefinition($this->prefix('LoginAttemptRule'), new ServiceDefinition()->setType(LoginAttemptRule::class));
        $builder->addDefinition($this->prefix('PasswordRequestAttemptRule'), new ServiceDefinition()->setType(PasswordRequestAttemptRule::class));
        $builder->addDefinition($this->prefix('PasswordHashRule'), new ServiceDefinition()->setType(PasswordHashRule::class));
        $builder->addDefinition($this->prefix('LoginRule'), new ServiceDefinition()->setType(LoginRule::class));
        $builder->addDefinition($this->prefix('GeoIpRule'), new ServiceDefinition()->setType(GeoIpRule::class));
        $builder->addDefinition($this->prefix('EmailChangeRule'), new ServiceDefinition()->setType(EmailChangeRule::class));
        $builder->addDefinition($this->prefix('LinkStateRule'), new ServiceDefinition()->setType(LinkStateRule::class));
        $builder->addDefinition($this->prefix('ResendActivationRule'), new ServiceDefinition()->setType(ResendActivationRule::class));
        $builder->addDefinition($this->prefix('SessionRule'), new ServiceDefinition()->setType(SessionRule::class));
        $builder->addDefinition($this->prefix('CurrentPasswordRule'), new ServiceDefinition()->setType(CurrentPasswordRule::class));
        $builder->addDefinition($this->prefix('RetentionRule'), new ServiceDefinition()->setType(RetentionRule::class));
        $builder->addDefinition($this->prefix('AccountDeletionRule'), new ServiceDefinition()->setType(AccountDeletionRule::class));
        $builder->addDefinition($this->prefix('PresenterAccessRule'), new ServiceDefinition()->setType(PresenterAccessRule::class));
        $builder->addDefinition($this->prefix('AutoLoginRule'), new ServiceDefinition()->setType(AutoLoginRule::class));
        $builder->addDefinition($this->prefix('GridTimeFormatter'), new ServiceDefinition()->setType(GridTimeFormatter::class));
        $builder->addDefinition($this->prefix('CurrentPasswordCheckService'), new ServiceDefinition()->setType(CurrentPasswordCheckService::class));
        $builder->addDefinition($this->prefix('LastAdministratorService'), new ServiceDefinition()->setType(LastAdministratorService::class));
        $builder->addDefinition($this->prefix('PasswordChangedMailService'), new ServiceDefinition()->setType(PasswordChangedMailService::class));
        $builder->addDefinition($this->prefix('UserDetailsControlFactory'), new ServiceDefinition()->setType(UserDetailsControlFactory::class));
        $builder->addDefinition($this->prefix('UserEmailControlFactory'), new ServiceDefinition()->setType(UserEmailControlFactory::class));
        $builder->addDefinition($this->prefix('UserPasswordControlFactory'), new ServiceDefinition()->setType(UserPasswordControlFactory::class));
        $builder->addDefinition(
            $this->prefix('DevelopmentMode'),
            new ServiceDefinition()
                ->setType(DevelopmentMode::class)
                ->setArguments(
                    [
                        $builder->parameters['debugMode'],
                    ],
                ),
        );
        $builder->addDefinition($this->prefix('TimeAgoFilter'), new ServiceDefinition()->setType(TimeAgoFilter::class));

        $builder->addDefinition($this->prefix('AutoLoginService'), new ServiceDefinition()->setType(AutoLoginService::class));
        $builder->addDefinition($this->prefix('AutoLoginTokenRule'), new ServiceDefinition()->setType(AutoLoginTokenRule::class));
        $builder->addDefinition($this->prefix('AutoLoginTokenService'), new ServiceDefinition()->setType(AutoLoginTokenService::class));
        $builder->addDefinition($this->prefix('IdentityFactory'), new ServiceDefinition()->setType(IdentityFactory::class));
        $builder->addDefinition($this->prefix('RoleFormMapper'), new ServiceDefinition()->setType(RoleFormMapper::class));
        $builder->addDefinition($this->prefix('UserFormMapper'), new ServiceDefinition()->setType(UserFormMapper::class));
        $builder->addDefinition($this->prefix('UserInlineFormMapper'), new ServiceDefinition()->setType(UserInlineFormMapper::class));
        $builder->addDefinition($this->prefix('UserProfileFormMapper'), new ServiceDefinition()->setType(UserProfileFormMapper::class));
        $builder->addDefinition($this->prefix('RegistrationFacade'), new ServiceDefinition()->setType(RegistrationFacade::class));
        $builder->addDefinition($this->prefix('ActivationFacade'), new ServiceDefinition()->setType(ActivationFacade::class));
        $builder->addDefinition($this->prefix('AdminRoleCreateFacade'), new ServiceDefinition()->setType(AdminRoleCreateFacade::class));
        $builder->addDefinition($this->prefix('AdminRoleRenameFacade'), new ServiceDefinition()->setType(AdminRoleRenameFacade::class));
        $builder->addDefinition($this->prefix('AdminRoleDeleteFacade'), new ServiceDefinition()->setType(AdminRoleDeleteFacade::class));
        $builder->addDefinition($this->prefix('AdminUserRoleAddFacade'), new ServiceDefinition()->setType(AdminUserRoleAddFacade::class));
        $builder->addDefinition($this->prefix('AdminUserRoleRemoveFacade'), new ServiceDefinition()->setType(AdminUserRoleRemoveFacade::class));
        $builder->addDefinition($this->prefix('UserProfileUpdateFacade'), new ServiceDefinition()->setType(UserProfileUpdateFacade::class));
        $builder->addDefinition($this->prefix('RoleLookupService'), new ServiceDefinition()->setType(RoleLookupService::class));
        $builder->addDefinition($this->prefix('LanguageRemovalRule'), new ServiceDefinition()->setType(LanguageRemovalRule::class));
        $builder->addDefinition($this->prefix('ProtectedRoleRule'), new ServiceDefinition()->setType(ProtectedRoleRule::class));
        $builder->addDefinition($this->prefix('AdminUserCreateFacade'), new ServiceDefinition()->setType(AdminUserCreateFacade::class));
        $builder->addDefinition($this->prefix('PasswordResetRequestFacade'), new ServiceDefinition()->setType(PasswordResetRequestFacade::class));
        $builder->addDefinition($this->prefix('PasswordResetMailService'), new ServiceDefinition()->setType(PasswordResetMailService::class));
        $builder->addDefinition($this->prefix('AdminUserUpdateFacade'), new ServiceDefinition()->setType(AdminUserUpdateFacade::class));
        $builder->addDefinition($this->prefix('AdminUserEmailFacade'), new ServiceDefinition()->setType(AdminUserEmailFacade::class));
        $builder->addDefinition($this->prefix('AdminUserPasswordFacade'), new ServiceDefinition()->setType(AdminUserPasswordFacade::class));
        $builder->addDefinition($this->prefix('BrowserNameService'), new ServiceDefinition()->setType(BrowserNameService::class));
        $builder->addDefinition($this->prefix('FormAttemptService'), new ServiceDefinition()->setType(FormAttemptService::class));
        $builder->addDefinition($this->prefix('UserLocaleService'), new ServiceDefinition()->setType(UserLocaleService::class));
        $builder->addDefinition($this->prefix('DefaultLanguageService'), new ServiceDefinition()->setType(DefaultLanguageService::class));
        $builder->addDefinition($this->prefix('GeoIpService'), new ServiceDefinition()->setType(GeoIpService::class));
        $builder->addDefinition($this->prefix('UserEmailChangeService'), new ServiceDefinition()->setType(UserEmailChangeService::class));
        $builder->addDefinition($this->prefix('RoleDataGrid'), new ServiceDefinition()->setType(RoleDataGrid::class));
        $builder->addDefinition($this->prefix('UserDataGrid'), new ServiceDefinition()->setType(UserDataGrid::class));
        $builder->addDefinition(
            $this->prefix('UserPasswordRequestAttemptCheckService'),
            new ServiceDefinition()->setType(UserPasswordRequestAttemptCheckService::class)
        );

        // generated factories of the grids of one user (the user goes to the constructor)
        $builder->addDefinition($this->prefix('UserRoleDataGridFactory'), new FactoryDefinition()->setImplement(UserRoleDataGridFactory::class));
        $builder->addDefinition($this->prefix('EmailDataGridFactory'), new FactoryDefinition()->setImplement(EmailDataGridFactory::class));
        $builder->addDefinition($this->prefix('PasswordHistoryGridFactory'), new FactoryDefinition()->setImplement(PasswordHistoryGridFactory::class));
        $builder->addDefinition($this->prefix('LoginGridFactory'), new FactoryDefinition()->setImplement(LoginGridFactory::class));

        // generated factories of the form controls
        $builder->addDefinition($this->prefix('EmailFormControlFactory'), new FactoryDefinition()->setImplement(EmailFormControlFactory::class));
        $builder->addDefinition($this->prefix('PasswordFormControlFactory'), new FactoryDefinition()->setImplement(PasswordFormControlFactory::class));
        $builder->addDefinition($this->prefix('UsernameFormControlFactory'), new FactoryDefinition()->setImplement(UsernameFormControlFactory::class));
    }
}
