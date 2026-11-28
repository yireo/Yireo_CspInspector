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
use Yireo\CspInspector\Console\Command\InspectCommand;
use Yireo\CspInspector\Util\FetchCspHeader;

class InspectCommandTest extends TestCase
{
    public function testInspectsRelativeUrlInStrictMode(): void
    {
        $commandTester = $this->execute(
            new Response(200, ['Content-Security-Policy' => "default-src 'self'; script-src 'self'"]),
            ['url' => 'checkout/cart']
        );

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString($this->getDefaultStoreUrl() . 'checkout/cart', $output);
        $this->assertStringContainsString('Strict Mode', $output);
        $this->assertStringContainsString('default-src', $output);
        $this->assertStringContainsString('script-src', $output);
    }

    public function testInspectsHomepageInReportingMode(): void
    {
        $commandTester = $this->execute(
            new Response(200, ['Content-Security-Policy-Report-Only' => "img-src 'self'"]),
            []
        );

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString($this->getDefaultStoreUrl(), $output);
        $this->assertStringContainsString('Reporting Mode', $output);
        $this->assertStringContainsString('img-src', $output);
    }

    public function testReportsRedirect(): void
    {
        $commandTester = $this->execute(new Response(302, ['Location' => '/customer/account/login']), []);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('/customer/account/login', $commandTester->getDisplay());
    }

    private function execute(Response $response, array $input): CommandTester
    {
        $clientFactory = $this->createMock(ClientFactory::class);
        $clientFactory->method('create')->willReturn(
            new Client(['handler' => HandlerStack::create(new MockHandler([$response]))])
        );

        $objectManager = ObjectManager::getInstance();
        $fetchCspHeader = $objectManager->create(FetchCspHeader::class, ['clientFactory' => $clientFactory]);
        $command = $objectManager->create(InspectCommand::class, ['fetchCspHeader' => $fetchCspHeader]);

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
