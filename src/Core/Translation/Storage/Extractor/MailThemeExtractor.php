<?php
/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PrestaShop\PrestaShop\Core\Translation\Storage\Extractor;

use PrestaShop\PrestaShop\Core\MailTemplate\ThemeCatalogInterface;
use PrestaShop\PrestaShop\Core\Translation\Storage\Provider\CatalogueLayersProviderInterface;
use PrestaShop\TranslationToolsBundle\Translation\Extractor\TwigExtractor;
use PrestaShop\TranslationToolsBundle\Twig\Extension\TranslationExtension;
use Psr\Log\LoggerInterface;
use Symfony\Component\Translation\Exception\InvalidArgumentException;
use Symfony\Component\Translation\MessageCatalogue;
use Twig\Environment;
use Twig\Error\Error;

/**
 * Extracts wordings from all available mail themes, including themes contributed by modules.
 */
final class MailThemeExtractor
{
    /**
     * Source wordings are independent of the requested locale and are extracted only once.
     */
    private ?MessageCatalogue $catalogue = null;

    /**
     * The Twig environment must be the one used by the injected Twig extractor.
     */
    public function __construct(
        private readonly ThemeCatalogInterface $themeCatalog,
        private readonly TwigTemplateResourcesResolver $resourcesResolver,
        private readonly TwigExtractor $twigExtractor,
        private readonly Environment $twig,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Returns a fresh catalogue so filtering or merging cannot alter the memoized wordings.
     * Domains remain dot-separated; the caller is responsible for normalizing and filtering them.
     */
    public function extract(string $locale): MessageCatalogue
    {
        if (null === $this->catalogue) {
            $this->catalogue = $this->buildCatalogue();
        }

        $catalogue = new MessageCatalogue($locale, $this->catalogue->all());
        foreach ($this->catalogue->getMetadata('', '') as $domain => $messages) {
            foreach ($messages as $key => $metadata) {
                $catalogue->setMetadata((string) $key, $metadata, $domain);
            }
        }

        return $catalogue;
    }

    /**
     * Resolves the catalogue after module hooks have contributed their themes and layouts.
     */
    private function buildCatalogue(): MessageCatalogue
    {
        $templates = [];
        foreach ($this->themeCatalog->listThemes() as $theme) {
            foreach ($theme->getLayouts() as $layout) {
                foreach ([$layout->getHtmlPath(), $layout->getTxtPath()] as $template) {
                    if (null !== $template && '' !== $template) {
                        $templates[$template] = $template;
                    }
                }
            }
        }

        $catalogue = new MessageCatalogue(CatalogueLayersProviderInterface::DEFAULT_LOCALE);
        $visitor = $this->twig->getExtension(TranslationExtension::class)->getTranslationNodeVisitor();
        foreach ($this->resourcesResolver->resolve($templates) as $filename) {
            // Keep a failed resource from contributing a partially extracted catalogue.
            $resourceCatalogue = new MessageCatalogue($catalogue->getLocale());
            try {
                $this->twigExtractor->extract($filename, $resourceCatalogue);
                $catalogue->addCatalogue($resourceCatalogue);
            } catch (Error|InvalidArgumentException $exception) {
                $this->logger->warning('Cannot extract translations from a mail theme template.', [
                    'template' => $filename,
                    'exception' => $exception,
                ]);
            } finally {
                // The existing extractor only disables its visitor after successful parsing.
                $visitor->disable();
            }
        }

        return $catalogue;
    }
}
