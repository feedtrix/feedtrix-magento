<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Controller;

use Magento\Framework\App\Action\Forward;
use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\RouterInterface;
use Magento\Framework\Url;

/**
 * Files in the store root -> module controllers (the files do not need to exist in pub/):
 * /llms.txt, /llms-full.txt, /llms-full/{n}.txt, /.well-known/ard.json, /.well-known/ucp, /agents.md
 * and /{32 hex}.txt (IndexNow key).
 */
class Router implements RouterInterface
{
    public function __construct(private readonly ActionFactory $actions)
    {
    }

    public function match(RequestInterface $request): ?ActionInterface
    {
        $identifier = trim((string) $request->getPathInfo(), '/');
        if ('llms.txt' === $identifier) {
            $target = ['llms', ['file' => 'llms']];
        } elseif ('llms-full.txt' === $identifier) {
            $target = ['llms', ['file' => 'full']];
        } elseif ('.well-known/ard.json' === $identifier) {
            $target = ['llms', ['file' => 'ard']];
        } elseif ('.well-known/ucp' === $identifier) {
            $target = ['llms', ['file' => 'ucp']];
        } elseif ('agents.md' === $identifier) {
            $target = ['llms', ['file' => 'agents']];
        } elseif (preg_match('#^llms-full/([1-9][0-9]{0,3})\.txt$#', $identifier, $m)) {
            $target = ['llms', ['file' => 'full-'.$m[1]]];
        } elseif (preg_match('/^([a-fA-F0-9]{32})\.txt$/', $identifier, $m)) {
            $target = ['key', ['key' => strtolower($m[1])]];
        } else {
            return null;
        }

        // the standard router reads the path, so the request gets the internal path of the module controller
        $request->setModuleName('feedtrix')->setControllerName('file')->setActionName($target[0])->setParams($target[1]);
        $request->setPathInfo('/feedtrix/file/'.$target[0]);
        $request->setAlias(Url::REWRITE_REQUEST_PATH_ALIAS, $identifier);

        return $this->actions->create(Forward::class);
    }
}
