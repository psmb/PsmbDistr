<?php
namespace Sfi\Site\Fusion;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\Flow\Annotations as Flow;
use Neos\Fusion\FusionObjects\AbstractFusionObject;
use Neos\Neos\Domain\Exception;
use Neos\Neos\Service\LinkingService;

/**
 * Memoizes glossary terms and compiled regexes per site context within a PHP request.
 */
class ReplaceTermsImplementation extends AbstractFusionObject
{
    /**
     * @Flow\Inject
     * @var LinkingService
     */
    protected $linkingService;

    /**
     * @var array<string, array<int, array{node: NodeInterface, identifier: string, variants: array<int, array{quick: string, replace: string}>}>>
     */
    protected static $compiledTermsBySite = [];

    /**
     * @var array<string, string>
     */
    protected static $termUriCache = [];

    /**
     * @return string
     * @throws Exception
     */
    public function evaluate()
    {
        $text = $this->fusionValue('value');
        if ($text === '' || $text === null) {
            return '';
        }

        $node = $this->fusionValue('node');
        if (!$node instanceof NodeInterface) {
            throw new Exception(sprintf('The current node must be an instance of NodeInterface, given: "%s".', gettype($text)), 1382624087);
        }
        if ($node->getContext()->getWorkspace()->getName() !== 'live') {
            return $text;
        }

        $absolute = (bool)$this->fusionValue('absolute');
        $documentNode = $this->fusionValue('documentNode');
        $documentIdentifier = $documentNode instanceof NodeInterface ? $documentNode->getIdentifier() : null;

        $compiledTerms = $this->getCompiledTerms($node);
        if (empty($compiledTerms)) {
            return $text;
        }

        $controllerContext = $this->runtime->getControllerContext();
        foreach ($compiledTerms as $entry) {
            if ($documentIdentifier !== null && $entry['identifier'] === $documentIdentifier) {
                continue;
            }
            $termUri = null;
            foreach ($entry['variants'] as $variant) {
                if (!preg_match($variant['quick'], $text)) {
                    continue;
                }
                if ($termUri === null) {
                    $uriKey = $entry['identifier'] . ':' . ($absolute ? '1' : '0') . ':' . $node->getContext()->getCurrentSiteNode()->getContextPath();
                    if (!isset(self::$termUriCache[$uriKey])) {
                        self::$termUriCache[$uriKey] = $this->linkingService->createNodeUri($controllerContext, $entry['node'], null, null, $absolute);
                    }
                    $termUri = self::$termUriCache[$uriKey];
                }
                $text = preg_replace($variant['replace'], '<a href="' . $termUri . '">$1</a>', $text);
            }
        }

        return $text;
    }

    /**
     * @param NodeInterface $node
     * @return array
     */
    protected function getCompiledTerms(NodeInterface $node)
    {
        $siteNode = $node->getContext()->getCurrentSiteNode();
        $cacheKey = $siteNode ? $siteNode->getContextPath() : $node->getContext()->getWorkspaceName();

        if (isset(self::$compiledTermsBySite[$cacheKey])) {
            return self::$compiledTermsBySite[$cacheKey];
        }

        $terms = $this->fusionValue('terms');
        $compiled = [];
        if (is_array($terms) || $terms instanceof \Traversable) {
            foreach ($terms as $term) {
                if (!$term instanceof NodeInterface) {
                    continue;
                }
                $rawVariants = $term->getProperty('replaceVariants');
                if (!$rawVariants) {
                    continue;
                }
                $variants = [];
                foreach (explode(',', $rawVariants) as $replacementVariant) {
                    $replacementVariant = trim($replacementVariant);
                    if ($replacementVariant === '') {
                        continue;
                    }
                    $pattern = str_replace('.', '\.', $replacementVariant);
                    $pattern = str_replace('(', '\(', $pattern);
                    $pattern = str_replace(')', '\)', $pattern);
                    $pattern = str_replace('[', '(', $pattern);
                    $pattern = str_replace(']', ')', $pattern);
                    $pattern = str_replace('+', '\w*?', $pattern);
                    $pattern = str_replace(' ', '\s*', $pattern);
                    $variants[] = [
                        'quick' => '/' . $pattern . '/ui',
                        'replace' => '/(?<!\w)(?=[\w\(])(' . $pattern . ')(?<=[\w\)])(?!\w)(?![^<]*<\/a>)/xmui',
                    ];
                }
                if (!empty($variants)) {
                    $compiled[] = [
                        'node' => $term,
                        'identifier' => $term->getIdentifier(),
                        'variants' => $variants,
                    ];
                }
            }
        }

        self::$compiledTermsBySite[$cacheKey] = $compiled;
        return $compiled;
    }
}
