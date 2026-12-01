<?php

declare(strict_types=1);

namespace Mistralys\X4\Mods\CargoSizesMod\FOMOD;

use Mistralys\X4\Mods\CargoSizesMod\Translation;

/**
 * Describes the constant, per-FOMOD values of an installer archive:
 * where it is written to, which extension folder it installs into,
 * and the texts used in its `info.xml`, `content.xml` and `ModuleConfig.xml`.
 *
 * @package X4 Cargo Sizes Mod
 * @subpackage FOMOD
 */
final readonly class FomodIdentity
{
    /**
     * @param string $zipPath Full path of the ZIP archive to create.
     * @param string $extensionFolderName Name of the extension folder the FOMOD installs into.
     * @param string $contentID The extension ID used in `content.xml`.
     * @param Translation $contentName The extension name used in `content.xml`.
     * @param Translation $contentDescription The extension description used in `content.xml`.
     * @param string $infoName The name shown in `fomod/info.xml`.
     * @param string $infoDescription The description shown in `fomod/info.xml`.
     * @param string $moduleName The module name used in `fomod/ModuleConfig.xml`.
     */
    public function __construct(
        public string $zipPath,
        public string $extensionFolderName,
        public string $contentID,
        public Translation $contentName,
        public Translation $contentDescription,
        public string $infoName,
        public string $infoDescription,
        public string $moduleName
    )
    {
    }
}
