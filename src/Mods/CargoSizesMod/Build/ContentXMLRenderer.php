<?php

declare(strict_types=1);

namespace Mistralys\X4\Mods\CargoSizesMod;

use Mistralys\X4\Database\Translations\Languages;
use Mistralys\X4\ExtractedData\DataFolders;

class ContentXMLRenderer
{
    private const XML_TEMPLATE = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<!-- Priority set to 91 to guarantee overriding DLC macros. -->
<content id="%1$s" name="%2$s" description="%3$s" author="%4$s" version="%5$s" date="%6$s" save="0" enabled="1" priority="91">
    %8$s
    %7$s
</content>
XML;
    private string $modID;
    private Translation $name;
    private Translation $description;
    private DataFolders $dataFolders;

    public function __construct(string $modID, Translation $name, Translation $description, DataFolders $dataFolders)
    {
        $this->modID = $modID;
        $this->name = $name;
        $this->description = $description;
        $this->dataFolders = $dataFolders;
    }

    /**
     * Renders the content for the `content.xml` file that is
     * used by X4 to display information on the mod in the
     * "Extensions" UI.
     *
     * @return string
     */
    public function render() : string
    {
        return sprintf(
            self::XML_TEMPLATE,
            $this->modID,
            self::escape($this->name->getInvariant()),
            self::escape($this->description->getInvariant()),
            ModInfo::MOD_AUTHOR,
            str_replace('.', '', ModInfo::getVersion()),
            date('Y-m-d'),
            $this->renderTranslations(),
            $this->renderDependencies()
        );
    }

    /**
     * Escapes dynamic text (such as a specialty ship's label) for use
     * in an XML attribute value.
     */
    private static function escape(string $text) : string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }

    private function renderTranslations() : string
    {
        $translations = array();

        foreach(array_keys(Languages::LANGUAGES) as $langID)
        {
            $translations[] = sprintf(
                '<text language="%d" name="%s" description="%s" author="%s" />',
                $langID,
                self::escape($this->name->getByLanguageID($langID)),
                self::escape($this->description->getByLanguageID($langID)),
                ModInfo::MOD_AUTHOR
            );
        }

        return implode("\n    ", $translations)."\n";
    }

    private function renderDependencies() : string
    {
        $dependencies = array();

        foreach($this->dataFolders->getAll() as $dataFolder)
        {
            if(!$dataFolder->isExtension()) {
                continue;
            }

            $dependencies[] = sprintf(
                '<dependency id="%s" optional="true" name="%s"/>',
                self::escape($dataFolder->getID()),
                self::escape($dataFolder->getLabel())
            );
        }

        return implode("\n    ", $dependencies)."\n";
    }
}