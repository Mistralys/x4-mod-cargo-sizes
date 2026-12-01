<?php
/**
 * Tests for the dependency rendering of {@see ContentXMLRenderer}.
 *
 * @package X4 Cargo Sizes Mod
 * @subpackage Tests
 */

declare(strict_types=1);

namespace CargoSizesModTests;

use DOMDocument;
use Mistralys\X4\Database\Translations\Languages;
use Mistralys\X4\ExtractedData\DataFolder;
use Mistralys\X4\ExtractedData\DataFolders;
use Mistralys\X4\Mods\CargoSizesMod\ContentXMLRenderer;
use Mistralys\X4\Mods\CargoSizesMod\Translation;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ContentXMLRendererTest extends TestCase
{
    private const string SPECIAL_LABEL = 'DLC "Split" & <Co>';

    public function testDependencyAttributesAreEscaped(): void
    {
        $dom = $this->render(array(
            $this->createFolder('ego_dlc_a&b', self::SPECIAL_LABEL, true)
        ));

        $dependencies = $dom->getElementsByTagName('dependency');

        $this->assertSame(1, $dependencies->length);
        $this->assertSame('ego_dlc_a&b', $dependencies->item(0)->getAttribute('id'));
        $this->assertSame(self::SPECIAL_LABEL, $dependencies->item(0)->getAttribute('name'));
        $this->assertSame('true', $dependencies->item(0)->getAttribute('optional'));
    }

    /**
     * Attributes are double-quoted and escaped with `ENT_COMPAT`, so single
     * quotes and non-ASCII characters are emitted literally as UTF-8.
     */
    public function testDependencyLabelWithSingleQuoteAndNonAsciiIsPreserved(): void
    {
        $label = "Kha'ak Ödland – Ünion";

        $dataFolders = $this->createDataFolders(array($this->createFolder('ego_dlc_khaak', $label, true)));
        $xml = $this->renderXML($dataFolders);

        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML($xml), 'content.xml must be well-formed.');

        $this->assertSame($label, $dom->getElementsByTagName('dependency')->item(0)->getAttribute('name'));
        $this->assertStringContainsString('name="'.$label.'"', $xml);
    }

    public function testSpecialtyLabelIsEscapedInNameAndDescription(): void
    {
        $label = 'Hyperion "X" & <Y>';

        $dom = $this->render(array(), $label);

        $content = $dom->getElementsByTagName('content')->item(0);
        $this->assertStringContainsString($label, $content->getAttribute('name'));
        $this->assertStringContainsString($label, $content->getAttribute('description'));

        $text = $dom->getElementsByTagName('text')->item(0);
        $this->assertNotNull($text, 'A text element must be rendered.');
        $this->assertStringContainsString($label, $text->getAttribute('name'));
        $this->assertStringContainsString($label, $text->getAttribute('description'));
    }

    public function testSpecialtyFomodTranslationHasNoMultiplier(): void
    {
        foreach(array(Languages::LANGUAGE_ENGLISH, Languages::LANGUAGE_GERMAN, Languages::LANGUAGE_FRENCH) as $langID) {
            foreach(array(Translation::TYPE_NAME_SPECIALTY_FOMOD, Translation::TYPE_DESCR_SPECIALTY_FOMOD) as $key) {
                $text = (new Translation($key, array('Hyperion')))->getByLanguageID($langID);

                $this->assertStringContainsString('Hyperion', $text);
                $this->assertStringNotContainsString('%', $text);
                $this->assertStringNotContainsString('x ', $text);
            }
        }
    }

    public function testNonExtensionFoldersAreSkipped(): void
    {
        $dom = $this->render(array(
            $this->createFolder('base_game', 'Base Game', false),
            $this->createFolder('ego_dlc_test', 'Test DLC', true)
        ));

        $dependencies = $dom->getElementsByTagName('dependency');

        $this->assertSame(1, $dependencies->length);
        $this->assertSame('ego_dlc_test', $dependencies->item(0)->getAttribute('id'));
    }

    public function testNoExtensionFoldersRenderNoDependency(): void
    {
        $dom = $this->render(array($this->createFolder('base_game', 'Base Game', false)));

        $this->assertSame(0, $dom->getElementsByTagName('dependency')->length);
    }

    /**
     * @param DataFolder[] $folders
     */
    private function createDataFolders(array $folders): DataFolders
    {
        $dataFolders = $this->createStub(DataFolders::class);
        $dataFolders->method('getAll')->willReturn($folders);

        return $dataFolders;
    }

    private function renderXML(DataFolders $dataFolders, string $specialtyLabel = 'Hyperion'): string
    {
        return (new ContentXMLRenderer(
            'test-id',
            new Translation(Translation::TYPE_NAME_SPECIALTY_FOMOD, array($specialtyLabel)),
            new Translation(Translation::TYPE_DESCR_SPECIALTY_FOMOD, array($specialtyLabel)),
            $dataFolders
        ))->render();
    }

    /**
     * @param DataFolder[] $folders
     */
    private function render(array $folders, string $specialtyLabel = 'Hyperion'): DOMDocument
    {
        $xml = $this->renderXML($this->createDataFolders($folders), $specialtyLabel);

        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML($xml), 'content.xml must be well-formed.');

        return $dom;
    }

    private function createFolder(string $id, string $label, bool $isExtension): DataFolder
    {
        $folder = $this->createStub(DataFolder::class);
        $folder->method('isExtension')->willReturn($isExtension);
        $folder->method('getID')->willReturn($id);
        $folder->method('getLabel')->willReturn($label);

        return $folder;
    }
}
