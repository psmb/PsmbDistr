<?php
namespace Sfi\Site\Helper;

use Flowpack\ElasticSearch\ContentRepositoryAdaptor\LoggerInterface;
use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\ContentRepository\Utility;
use Neos\Eel\ProtectedContextAwareInterface;
use Neos\Flow\Annotations as Flow;

class SiteHelper implements ProtectedContextAwareInterface
{
    /**
     * @Flow\Inject
     * @var \Doctrine\Common\Persistence\ObjectManager
     */
    protected $entityManager;

    /**
     * @Flow\Inject
     * @var LoggerInterface
     */
    protected $logger;

    /**
     * @param string $url
     * @return integer|null
     */
    public function resolveAncientUrl($url)
    {
        if (!$url || !is_string($url)) {
            $this->logger->log('Ancient url not resolved: empty url', \LOG_NOTICE);
            return null;
        }
        $statement = $this->entityManager->getConnection()->prepare(
            'SELECT value_id FROM tx_realurl_uniqalias_old WHERE value_alias = ? LIMIT 1'
        );
        $statement->execute([$url]);
        $result = $statement->fetchAll();
        if ($result) {
            return intval($result[0]['value_id']);
        }
        $this->logger->log(sprintf('Ancient url not resolved: %s', $url), \LOG_NOTICE);
        return null;
    }

    /**
     * Resolve a legacy News article by its originalIdentifier without loading all News nodes.
     *
     * @param NodeInterface|null $site
     * @param string|int|null $originalIdentifier
     * @return NodeInterface|null
     */
    public function findNewsByOriginalIdentifier($site, $originalIdentifier)
    {
        if (!$site instanceof NodeInterface || $originalIdentifier === null || $originalIdentifier === '') {
            return null;
        }
        $originalIdentifier = (string)$originalIdentifier;
        $context = $site->getContext();
        $dimensionsHash = Utility::sortDimensionValueArrayAndReturnDimensionsHash($context->getDimensions());
        $parentPath = $site->getPath() . '/a';

        $statement = $this->entityManager->getConnection()->prepare(
            "SELECT path FROM neos_contentrepository_domain_model_nodedata
             WHERE parentpathhash = ? AND workspace = ? AND dimensionshash = ? AND removed = 0
               AND JSON_UNQUOTE(JSON_EXTRACT(properties, '$.originalIdentifier')) = ?
             LIMIT 1"
        );
        $statement->execute([md5($parentPath), $context->getWorkspaceName(), $dimensionsHash, $originalIdentifier]);
        $path = $statement->fetchColumn();
        if (!$path || !is_string($path)) {
            return null;
        }

        $node = $site->getNode($path);
        if (!$node instanceof NodeInterface || !$node->getNodeType()->isOfType('Sfi.Site:News')) {
            return null;
        }
        return $node;
    }

    /**
     * All methods are considered safe
     *
     * @param string $methodName
     * @return boolean
     */
    public function allowsCallOfMethod($methodName)
    {
        return true;
    }
}
