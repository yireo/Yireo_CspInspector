<?php declare(strict_types=1);

namespace Yireo\CspInspector\Test\Integration\Console;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Console\CommandListInterface;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Yireo\CspInspector\Console\Command\AbstractInspectCommand;
use Yireo\CspInspector\Console\Command\InspectCommand;
use Yireo\CspInspector\Console\Command\InspectPolicyCommand;
use Yireo\CspInspector\Util\FetchCspHeader\Proxy;

class CommandListTest extends TestCase
{
    /**
     * @dataProvider getCommands
     */
    public function testCommandIsRegistered(string $key, string $class, string $name): void
    {
        $commands = ObjectManager::getInstance()->get(CommandListInterface::class)->getCommands();

        $this->assertArrayHasKey($key, $commands);
        $this->assertInstanceOf($class, $commands[$key]);
        $this->assertSame($name, $commands[$key]->getName());
    }

    /**
     * @dataProvider getCommands
     */
    public function testCommandUsesLazyFetcherProxy(string $key): void
    {
        $command = ObjectManager::getInstance()->get(CommandListInterface::class)->getCommands()[$key];
        $fetchCspHeader = (new ReflectionProperty(AbstractInspectCommand::class, 'fetchCspHeader'))
            ->getValue($command);

        $this->assertInstanceOf(Proxy::class, $fetchCspHeader);
        $this->assertNull((new ReflectionProperty(Proxy::class, '_subject'))->getValue($fetchCspHeader));
    }

    public static function getCommands(): array
    {
        return [
            ['yireo_cspinspector_inspect', InspectCommand::class, 'csp:inspect'],
            ['yireo_cspinspector_inspect_policy', InspectPolicyCommand::class, 'csp:inspect:policy'],
        ];
    }
}
