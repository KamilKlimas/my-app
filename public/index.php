<?php

declare(strict_types=1);

use App\Controller\AccountController;
use App\Controller\AdminController;
use App\Controller\Api\DemoStatusController;
use App\Controller\Api\DemoUploadController;
use App\Controller\Api\DuelController as ApiDuelController;
use App\Controller\Api\HotspotController as ApiHotspotController;
use App\Controller\DefaultController;
use App\Controller\DemoController;
use App\Controller\HotspotController;
use App\Controller\LocaleController;
use App\Controller\SecurityController;
use App\Controller\TrainingController;
use App\Database\ConnectionFactory;
use App\Database\ConnectionFailed;
use App\Database\DatabaseConfig;
use App\Http\Access;
use App\Http\AccessGuard;
use App\Http\ApiPath;
use App\Http\Csrf;
use App\Http\CurrentUser;
use App\Http\HttpException;
use App\Http\JsonResponse;
use App\Http\NotFound;
use App\Http\Redirect;
use App\Http\RequestSizeGuard;
use App\Http\ServiceUnavailable;
use App\Http\Session;
use App\I18n\Locale;
use App\I18n\Translator;
use App\Repository\PdoDemoRepository;
use App\Repository\PdoDuelRepository;
use App\Repository\PdoHotspotRepository;
use App\Repository\PdoMapRepository;
use App\Repository\PdoPatternRepository;
use App\Repository\PdoUserRepository;
use App\Routing;
use App\Service\AccountService;
use App\Service\AuthService;
use App\Service\DemoService;
use App\Service\DemoUploadService;
use App\Service\DuelService;
use App\Service\HotspotService;
use App\Service\LocalDemoStorage;
use App\View\View;

require_once dirname(__DIR__) . '/vendor/autoload.php';

$isApi = ApiPath::matches($_SERVER['REQUEST_URI']);
$json = new JsonResponse();

try {
    $session = Session::start(Session::secureFromEnvironment(getenv()));
    $csrf = new Csrf($session);
    $csrf->ensureToken();
    $locale = Locale::resolve($session->string(Locale::SESSION_KEY), $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? null);
    $view = new View(Translator::forLocale($locale), $csrf, $_SERVER['REQUEST_URI']);
    RequestSizeGuard::fromIni((string) ini_get('post_max_size'))
        ->check($_SERVER['REQUEST_METHOD'], $_SERVER['CONTENT_LENGTH'] ?? null);
    $csrf->verifyRequest(
        $_SERVER['REQUEST_METHOD'],
        $_POST,
        $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null,
    );
    $database = (new ConnectionFactory())->create(DatabaseConfig::fromEnvironment(getenv()));

    $userRepository = new PdoUserRepository($database);
    $authService = new AuthService($userRepository);
    $currentUser = new CurrentUser($session, $userRepository);
    $securityController = fn (): SecurityController => new SecurityController(
        $view,
        $authService,
        $session,
        $csrf,
        $currentUser,
        $locale,
    );
    $accountService = new AccountService($userRepository);
    $localeController = fn (): LocaleController => new LocaleController($session, $currentUser, $accountService);
    $accountController = fn (): AccountController => new AccountController($view, $currentUser, $accountService);

    $mapRepository = new PdoMapRepository($database);
    $demoRepository = new PdoDemoRepository($database);
    $demoService = new DemoService($demoRepository);
    $duelService = new DuelService(
        new PdoDuelRepository($database),
        $demoRepository,
        new PdoPatternRepository($database),
        $mapRepository,
    );
    $uploadService = new DemoUploadService($demoRepository, new LocalDemoStorage(dirname(__DIR__) . '/storage'));
    $demoController = fn (): DemoController => new DemoController(
        $view,
        $currentUser,
        $demoService,
        $uploadService,
        $duelService,
    );
    $hotspotService = new HotspotService(new PdoHotspotRepository($database), $mapRepository);
    $hotspotController = fn (): HotspotController => new HotspotController(
        $view,
        $currentUser,
        $demoService,
        $hotspotService,
    );
    $trainingController = fn (): TrainingController => new TrainingController($view, $currentUser);
    $demoStatusController = fn (): DemoStatusController => new DemoStatusController($currentUser, $demoService, $json);
    $demoUploadController = fn (): DemoUploadController => new DemoUploadController($currentUser, $uploadService, $json);
    $apiDuelController = fn (): ApiDuelController => new ApiDuelController($currentUser, $duelService, $json);
    $apiHotspotController = fn (): ApiHotspotController => new ApiHotspotController(
        $currentUser,
        $demoService,
        $hotspotService,
        $json,
    );
    $adminController = fn (): AdminController => new AdminController($view, $currentUser);

    $routing = new Routing(new AccessGuard($currentUser, $isApi));
    $routing->get('/login', $securityController, 'login', Access::Guest);
    $routing->post('/login', $securityController, 'authenticate', Access::Guest);
    $routing->get('/register', $securityController, 'register', Access::Guest);
    $routing->post('/register', $securityController, 'createAccount', Access::Guest);
    $routing->post('/logout', $securityController, 'logout', Access::Anyone);
    $routing->post('/locale', $localeController, 'change', Access::Anyone);
    $routing->get('/account', $accountController, 'show', Access::User);
    $routing->post('/account/steam', $accountController, 'changeSteamId', Access::User);
    $routing->get('/demos', $demoController, 'index', Access::User);
    $routing->post('/demos', $demoController, 'upload', Access::User);
    $routing->get('/demos/{id}', $demoController, 'show', Access::User);
    $routing->post('/demos/{id}/player', $demoController, 'choosePlayer', Access::User);
    $routing->get('/hotspots', $hotspotController, 'index', Access::User);
    $routing->get('/training', $trainingController, 'index', Access::User);
    $routing->get('/admin', $adminController, 'index', Access::Admin);
    $routing->post('/api/demos', $demoUploadController, 'create', Access::User);
    $routing->get('/api/demos/{id}/status', $demoStatusController, 'show', Access::User);
    $routing->get('/api/duels/{id}', $apiDuelController, 'show', Access::User);
    $routing->get('/api/hotspots', $apiHotspotController, 'index', Access::User);
    $routing->get('/', $securityController, 'home', Access::Anyone);

    $routeFound = $routing->dispatch(
        $_SERVER['REQUEST_METHOD'],
        $_SERVER['REQUEST_URI'],
    );

    if (!$routeFound) {
        throw new NotFound();
    }
} catch (Redirect $redirect) {
    header('Location: ' . $redirect->path(), true, 303);
} catch (HttpException|ConnectionFailed $error) {
    $error = $error instanceof ConnectionFailed ? new ServiceUnavailable() : $error;

    if ($isApi) {
        $json->sendError($error);
    } else {
        (new DefaultController($view))->error($error);
    }
}