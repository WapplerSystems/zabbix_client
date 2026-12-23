<?php
declare(strict_types=1);

namespace WapplerSystems\ZabbixClient\Middleware;

/**
 * This file is part of the "zabbix_client" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */


use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Log\Logger;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Http\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\MiddlewareInterface;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use WapplerSystems\ZabbixClient\Exception\InvalidOperationException;
use WapplerSystems\ZabbixClient\Authorization\IpAuthorizationProvider;
use WapplerSystems\ZabbixClient\Authentication\KeyAuthenticationProvider;
use WapplerSystems\ZabbixClient\OperationManager;


class ZabbixClient implements MiddlewareInterface
{

    public function __construct(
        private readonly OperationManager $operationManager
    ) {

    }

    /**
     * Calls the "unavailableAction" of the error controller if the system is in maintenance mode.
     * This only applies if the REMOTE_ADDR does not match the devIpMask
     *
     * @param ServerRequestInterface $request
     * @param RequestHandlerInterface $handler
     * @return ResponseInterface
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {

        $requestedUri = $request->getUri();
        if (str_starts_with($requestedUri->getPath(), '/zabbixclient/')) {
            return $this->processRequest($request);
        }

        return $handler->handle($request);
    }

    private function processRequest(ServerRequestInterface $request)
    {
        /** @var Response $response */
        $response = GeneralUtility::makeInstance(Response::class);

        $ip = GeneralUtility::getIndpEnv('REMOTE_ADDR');
        $ipAuthorizationProvider = new IpAuthorizationProvider();
        if (!$ipAuthorizationProvider->isAuthorized($ip)) {
            return $response->withStatus(403, 'Not allowed');
        }

        $keyAuthenticationProvider = new KeyAuthenticationProvider();
        if (!$keyAuthenticationProvider->isKeyConfigured()) {
            /** @var $logger Logger */
            $logger = GeneralUtility::makeInstance(LogManager::class)->getLogger(__CLASS__);
            $logger->warning('Request denied: no API key configured in the extension settings', ['ip' => $ip]);

            return $response->withStatus(403, 'Not allowed');
        }

        // The key is only accepted in the POST body: in the query string it would end up
        // in web server access logs, proxy logs and the browser history.
        $parsedBody = $request->getParsedBody();
        $key = is_array($parsedBody) ? (string)($parsedBody['key'] ?? '') : '';
        if (!$keyAuthenticationProvider->hasValidKey($key)) {
            /** @var Response $response */
            $response = GeneralUtility::makeInstance(Response::class);

            /** @var $logger Logger */
            $logger = GeneralUtility::makeInstance(LogManager::class)->getLogger(__CLASS__);
            $logger->error('API key wrong', ['ip' => $_SERVER['REMOTE_ADDR']]);

            return $response->withStatus(403, 'API key wrong');
        }

        $operation = $request->getParsedBody()['operation'] ?? $request->getQueryParams()['operation'] ?? null;
        $params = array_merge(is_array($parsedBody) ? $parsedBody : [], $request->getQueryParams());
        unset($params['key']);


        // Operations run outside the frontend rendering, but core code reads TypoScript "config." and
        // normalizedParams from the global request (e.g. ListUtility -> SystemResourcePublisher::generateUri()).
        // Provide an empty config array and keep the attributes of the incoming request.
        $frontendTypoScript = new FrontendTypoScript(new RootNode(), [], [], []);
        $frontendTypoScript->setSetupArray([]);
        $frontendTypoScript->setConfigArray([]);
        $GLOBALS['TYPO3_REQUEST'] = $request
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('frontend.typoscript', $frontendTypoScript);

        if ($operation !== null && $operation !== '') {
            try {
                $result = $this->operationManager->executeOperation($operation, $params);
            } catch (InvalidOperationException $ex){
                return $response->withStatus(404,  $ex->getMessage());
            } catch (\Exception $ex) {
                // Details go to the log only, the status line is visible to every caller
                GeneralUtility::makeInstance(LogManager::class)->getLogger(__CLASS__)->error(
                    'Operation {operation} failed: {exception}',
                    ['operation' => (string)$operation, 'exception' => $ex]
                );
                return $response->withStatus(500, 'Operation failed');
            }

            if ($result !== null) {
                return new JsonResponse($result->toArray());
            }
        }

        return $response->withStatus(404, 'operation or service parameter not set');
    }
}
