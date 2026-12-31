<?php

namespace Sfi\Site\Aspects;

use Doctrine\Common\Persistence\ObjectManager;
use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\ContentRepository\Utility;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Aop\JoinPointInterface;
use Neos\Neos\Domain\Service\ContentContext;

/**
 * Direct SQL routing shortcut for public live requests so cold misses on large flat folders
 * (/a, /sv, /s, /blogs, /themes, /tags, etc.) do not hydrate thousands of siblings.
 *
 * @Flow\Aspect
 * @Flow\Scope("singleton")
 */
class RoutingAspect
{
    /**
     * @Flow\Inject
     * @var ObjectManager
     */
    protected $entityManager;

    /**
     * @param JoinPointInterface $joinPoint
     * @Flow\Around("method(Neos\Neos\Routing\FrontendNodeRoutePartHandler->getRelativeNodePathByUriPathSegmentProperties())")
     * @return string|boolean
     */
    public function speedupRouting(JoinPointInterface $joinPoint)
    {
        /** @var NodeInterface $siteNode */
        $siteNode = $joinPoint->getMethodArgument('siteNode');
        $relativeRequestPath = (string)$joinPoint->getMethodArgument('relativeRequestPath');

        if ($relativeRequestPath === '') {
            return $joinPoint->getAdviceChain()->proceed($joinPoint);
        }

        $context = $siteNode->getContext();
        if (
            !$context instanceof ContentContext
            || $context->getWorkspaceName() !== 'live'
            || $context->isInBackend()
            || $context->isInvisibleContentShown()
            || $context->isRemovedContentShown()
            || $context->isInaccessibleContentShown()
        ) {
            return $joinPoint->getAdviceChain()->proceed($joinPoint);
        }

        $dimensions = $context->getDimensions();
        foreach ($dimensions as $values) {
            if (!is_array($values) || count($values) !== 1) {
                return $joinPoint->getAdviceChain()->proceed($joinPoint);
            }
        }

        $dimensionsHash = Utility::sortDimensionValueArrayAndReturnDimensionsHash($dimensions);
        $connection = $this->entityManager->getConnection();
        $sitePath = $siteNode->getPath();
        $currentPath = $sitePath;
        $relativeSegments = [];

        try {
            $statement = $connection->prepare(
                "SELECT path FROM neos_contentrepository_domain_model_nodedata
                 WHERE parentpathhash = ? AND workspace = 'live' AND dimensionshash = ? AND removed = 0 AND hidden = 0
                   AND JSON_UNQUOTE(JSON_EXTRACT(properties, '$.uriPathSegment')) = ?
                 LIMIT 2"
            );

            foreach (explode('/', $relativeRequestPath) as $segment) {
                if ($segment === '') {
                    return false;
                }
                $statement->execute([md5($currentPath), $dimensionsHash, $segment]);
                $rows = $statement->fetchAll(\PDO::FETCH_COLUMN);
                if (count($rows) === 0) {
                    return false;
                }
                if (count($rows) > 1) {
                    // Ambiguous segment: delegate to standard Neos traversal.
                    return $joinPoint->getAdviceChain()->proceed($joinPoint);
                }
                $matchedPath = $rows[0];
                if (dirname($matchedPath) !== $currentPath) {
                    return $joinPoint->getAdviceChain()->proceed($joinPoint);
                }
                $currentPath = $matchedPath;
                $relativeSegments[] = basename($matchedPath);
            }

            $relativePath = implode('/', $relativeSegments);
            // Validate visibility, node type, and access control through Neos itself.
            $node = $siteNode->getNode($relativePath);
            if (!$node instanceof NodeInterface || !$node->getNodeType()->isOfType('Neos.Neos:Document')) {
                return false;
            }
            return $relativePath;
        } catch (\Throwable $e) {
            return $joinPoint->getAdviceChain()->proceed($joinPoint);
        }
    }
}
