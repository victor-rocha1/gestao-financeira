<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link      https://cakephp.org CakePHP(tm) Project
 * @since     3.3.0
 * @license   https://opensource.org/licenses/mit-license.php MIT License
 */
namespace App;

use App\Middleware\CabecalhosDeSegurancaMiddleware;
use App\Middleware\HostHeaderMiddleware;
use App\Middleware\ManterSessaoMiddleware;
use App\Middleware\VersaoDaSessaoMiddleware;
use Authentication\AuthenticationService;
use Authentication\AuthenticationServiceInterface;
use Authentication\AuthenticationServiceProviderInterface;
use Authentication\Middleware\AuthenticationMiddleware;
use Cake\Core\Configure;
use Cake\Core\ContainerInterface;
use Cake\Datasource\FactoryLocator;
use Cake\Error\Middleware\ErrorHandlerMiddleware;
use Cake\Event\EventManagerInterface;
use Cake\Http\BaseApplication;
use Cake\Http\Middleware\BodyParserMiddleware;
use Cake\Http\Middleware\CsrfProtectionMiddleware;
use Cake\Http\Middleware\HttpsEnforcerMiddleware;
use Cake\Http\Middleware\RateLimitMiddleware;
use Cake\Http\Middleware\SecurityHeadersMiddleware;
use Cake\Http\MiddlewareQueue;
use Cake\ORM\Locator\TableLocator;
use Cake\Routing\Middleware\AssetMiddleware;
use Cake\Routing\Middleware\RoutingMiddleware;
use Cake\Routing\Router;
use League\OAuth2\Client\Provider\Google;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Application setup class.
 *
 * This defines the bootstrapping logic and middleware layers you
 * want to use in your application.
 *
 * @extends \Cake\Http\BaseApplication<\App\Application>
 */
class Application extends BaseApplication implements AuthenticationServiceProviderInterface
{
    /**
     * Load all the application configuration and bootstrap logic.
     *
     * @return void
     */
    public function bootstrap(): void
    {
        // Call parent to load bootstrap from files.
        parent::bootstrap();

        // By default, does not allow fallback classes.
        FactoryLocator::add(
            'Table',
            (new TableLocator())->allowFallbackClass(false),
        );
    }

    /**
     * Setup the middleware queue your application will use.
     *
     * @param \Cake\Http\MiddlewareQueue $middlewareQueue The middleware queue to setup.
     * @return \Cake\Http\MiddlewareQueue The updated middleware queue.
     */
    public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
    {
        $producao = !Configure::read('debug');
        $middlewareQueue
            // Cabeçalhos de segurança (HT-05) em toda resposta, inclusive erros e arquivos:
            // ficam antes do tratamento de erro para envolver também as páginas de erro.
            ->add((new SecurityHeadersMiddleware())
                ->noSniff()
                ->noOpen()
                ->setXFrameOptions(SecurityHeadersMiddleware::DENY)
                ->setReferrerPolicy(SecurityHeadersMiddleware::SAME_ORIGIN)
                ->setCrossDomainPolicy(SecurityHeadersMiddleware::NONE)
                ->setPermissionsPolicy('camera=(), microphone=(), geolocation=(), payment=()'))
            // noindex e política de conteúdo restrita.
            ->add(new CabecalhosDeSegurancaMiddleware())

            // Catch any exceptions in the lower layers,
            // and make an error page/response
            ->add(new ErrorHandlerMiddleware(Configure::read('Error'), $this))

            // HTTPS obrigatório no servidor (HT-05): GET por http vai para https, outro método é
            // recusado. HSTS por um ano. No computador, com debug, http continua valendo.
            ->add(new HttpsEnforcerMiddleware([
                'hsts' => $producao ? ['maxAge' => 31536000, 'includeSubDomains' => true] : null,
            ]))

            // Validate Host header to prevent Host Header Injection attacks.
            // In production, ensures App.fullBaseUrl is configured and validates
            // the incoming Host header against it.
            ->add(new HostHeaderMiddleware())

            // Limite de tentativas na entrada (HU-01): 10 por minuto por IP, só em /entrar.
            ->add(new RateLimitMiddleware([
                'limit' => 10,
                'window' => 60,
                'strategy' => RateLimitMiddleware::STRATEGY_FIXED_WINDOW,
                'cache' => 'limite_entrada',
                'message' => 'Muitas tentativas. Espere um minuto e tente de novo.',
                'skipCheck' => function (ServerRequestInterface $pedido): bool {
                    return !str_starts_with($pedido->getUri()->getPath(), '/entrar');
                },
            ]))

            // Handle plugin/theme assets like CakePHP normally does.
            ->add(new AssetMiddleware([
                'cacheTime' => Configure::read('Asset.cacheTime'),
            ]))

            // Add routing middleware.
            // If you have a large number of routes connected, turning on routes
            // caching in production could improve performance.
            // See https://github.com/CakeDC/cakephp-cached-routing
            ->add(new RoutingMiddleware($this))

            // Parse various types of encoded request bodies so that they are
            // available as array through $request->getData()
            // https://book.cakephp.org/5/en/controllers/middleware.html#body-parser-middleware
            ->add(new BodyParserMiddleware())

            // Cross Site Request Forgery (CSRF) Protection Middleware
            // https://book.cakephp.org/5/en/security/csrf.html#cross-site-request-forgery-csrf-middleware
            ->add(new CsrfProtectionMiddleware([
                'httponly' => true,
                // No servidor, o cookie do token só anda por https.
                'secure' => $producao,
                'samesite' => 'Lax',
            ]))

            // Fechar o navegador não encerra a sessão: o cookie dela vale 24 h desde o último uso (HU-02).
            ->add(new ManterSessaoMiddleware())

            // Login (HU-01): quem não entrou vai para /entrar e depois volta para o link pedido.
            // Fica antes do PerfilDoEnderecoMiddleware, que o plugin Financeiro põe no fim da fila.
            ->add(new AuthenticationMiddleware($this))

            // Sessão com versão antiga ou de usuário que não existe mais volta para a entrada (HU-02).
            ->add(new VersaoDaSessaoMiddleware());

        return $middlewareQueue;
    }

    /**
     * Login só pela sessão. A sessão nasce no retorno do Google (EntradaController).
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Requisição
     * @return \Authentication\AuthenticationServiceInterface
     */
    public function getAuthenticationService(ServerRequestInterface $request): AuthenticationServiceInterface
    {
        $servico = new AuthenticationService([
            'unauthenticatedRedirect' => '/entrar',
            'queryParam' => 'redirect',
        ]);
        $servico->loadAuthenticator('Authentication.Session');

        return $servico;
    }

    /**
     * Register application container services.
     *
     * @param \Cake\Core\ContainerInterface $container The Container to update.
     * @return void
     * @link https://book.cakephp.org/5/en/development/dependency-injection.html#dependency-injection
     */
    public function services(ContainerInterface $container): void
    {
        // Cliente do Google da entrada (HU-01). Montado só quando uma ação pede.
        $container->add(Google::class, fn(): Google => new Google([
            'clientId' => (string)Configure::read('Google.clientId'),
            'clientSecret' => (string)Configure::read('Google.clientSecret'),
            'redirectUri' => Router::url('/entrar/google/retorno', true),
        ]));
    }

    /**
     * Register custom event listeners here
     *
     * @param \Cake\Event\EventManagerInterface $eventManager
     * @return \Cake\Event\EventManagerInterface
     * @link https://book.cakephp.org/5/en/core-libraries/events.html#registering-listeners
     */
    public function events(EventManagerInterface $eventManager): EventManagerInterface
    {
        // $eventManager->on(new SomeCustomListenerClass());

        return $eventManager;
    }
}
