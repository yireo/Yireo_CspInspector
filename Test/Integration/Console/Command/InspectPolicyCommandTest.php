<?php declare(strict_types=1);

namespace Yireo\CspInspector\Test\Integration\Console\Command;

use GuzzleHttp\Client;
use GuzzleHttp\ClientFactory;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Magento\Framework\App\ObjectManager;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\CspInspector\Console\Command\InspectPolicyCommand;
use Yireo\CspInspector\Util\FetchCspHeader;

class InspectPolicyCommandTest extends TestCase
{
    public function testInspectsPolicyOfRelativeUrl(): void
    {
        $commandTester = $this->execute(
            new Response(200, ['Content-Security-Policy' => "script-src 'self' 'sha384-abc=' https://cdn.test"]),
            ['policy' => 'script-src', 'url' => '/checkout/cart']
        );

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $output = $commandTester->getDisplay();
        $this->assertMatchesRegularExpression("/Generic\s*\|\s*'self'/", $output);
        $this->assertMatchesRegularExpression("/Hash\s*\|\s*'sha384-abc='/", $output);
        $this->assertMatchesRegularExpression('#Domain\s*\|\s*https://cdn\.test#', $output);
    }

    public function testFailsForUnknownPolicyWithStoreUrl(): void
    {
        $commandTester = $this->execute(
            new Response(200, ['Content-Security-Policy' => "script-src 'self'"]),
            ['policy' => 'foo-src', 'url' => 'checkout/cart']
        );

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString(
            'Policy "foo-src" not found for URL ' . $this->getDefaultStoreUrl() . 'checkout/cart',
            $commandTester->getDisplay()
        );
    }

    private function execute(Response $response, array $input): CommandTester
    {
        $clientFactory = $this->createMock(ClientFactory::class);
        $clientFactory->method('create')->willReturn(
            new Client(['handler' => HandlerStack::create(new MockHandler([$response]))])
        );

        $objectManager = ObjectManager::getInstance();
        $fetchCspHeader = $objectManager->create(FetchCspHeader::class, ['clientFactory' => $clientFactory]);
        $command = $objectManager->create(InspectPolicyCommand::class, ['fetchCspHeader' => $fetchCspHeader]);

        $commandTester = new CommandTester($command);
        $commandTester->execute($input);

        return $commandTester;
    }

    private function getDefaultStoreUrl(): string
    {
        $store = ObjectManager::getInstance()->get(StoreManagerInterface::class)->getDefaultStoreView();
        $this->assertInstanceOf(Store::class, $store);

        return $store->getUrl();
    }
}
