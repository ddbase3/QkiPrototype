<?php declare(strict_types=1);

namespace Qualitus\QkiPrototype;

use Base3\Api\ICheck;
use Base3\Api\IContainer;
use Base3\Api\IPlugin;

class QkiPrototypePlugin implements IPlugin, ICheck {

	public function __construct(private readonly IContainer $container) {}

        // Implementation of IBase

        public static function getName(): string {
                return "qkiprototypeplugin";
        }

        // Implementation of IPlugin

        public function init() {

		$this->container
			->set(self::getName(), $this, IContainer::SHARED);
	}

        // Implementation of ICheck

        public function checkDependencies() {
                return array(
                        "base3iliasplugin_installed" => $this->container->get('base3iliasplugin') ? "Ok" : "base3iliasplugin not installed"
                );
        }
}
