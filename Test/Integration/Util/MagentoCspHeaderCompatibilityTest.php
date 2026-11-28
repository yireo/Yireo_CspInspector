<?php declare(strict_types=1);

namespace Yireo\CspInspector\Test\Integration\Util;

use GuzzleHttp\Client;
use GuzzleHttp\ClientFactory;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Magento\Csp\Api\CspRendererInterface;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\TestFramework\TestCase\AbstractController;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\CspInspector\Console\Command\InspectPolicyCommand;
use Yireo\CspInspector\Model\CspHeader;
use Yireo\CspInspector\Util\FetchCspHeader;

/**
 * @magentoAppArea frontend
 */
class MagentoCspHeaderCompatibilityTest extends AbstractController
{
    /**
     * @magentoConfigFixture current_store csp/mode/storefront/report_only 0
     */
    public function testParsesEnforcedMagentoCspHeader(): void
    {
        $headers = $this->getMagentoCspHeaders();
        $this->assertArrayHasKey('Content-Security-Policy', $headers);
        $this->assertArrayNotHasKey('Content-Security-Policy-Report-Only', $headers);

        $cspHeader = $this->fetchWithHeaders($headers);

        $this->assertFalse($cspHeader->isReporting());
        $this->assertPoliciesMatch($headers['Content-Security-Policy'], $cspHeader);
    }

    /**
     * @magentoConfigFixture current_store csp/mode/storefront/report_only 1
     */
    public function testParsesReportOnlyMagentoCspHeader(): void
    {
        $headers = $this->getMagentoCspHeaders();
        $this->assertArrayHasKey('Content-Security-Policy-Report-Only', $headers);
        $this->assertArrayNotHasKey('Content-Security-Policy', $headers);

        $cspHeader = $this->fetchWithHeaders($headers);

        $this->assertTrue($cspHeader->isReporting());
        $this->assertPoliciesMatch($headers['Content-Security-Policy-Report-Only'], $cspHeader);
    }

    /**
     * @magentoConfigFixture current_store csp/mode/storefront/report_only 0
     */
    public function testKeepsReportOnlyHeaderNextToEnforcedMagentoCspHeader(): void
    {
        $headers = $this->getMagentoCspHeaders();
        $headers['Content-Security-Policy-Report-Only'] = ["img-src 'self' https://report-only.test"];

        $cspHeader = $this->fetchWithHeaders($headers);

        $this->assertFalse($cspHeader->isReporting());
        $this->assertPoliciesMatch($headers['Content-Security-Policy'], $cspHeader);
        $this->assertSame(
            ['img-src' => ["'self'", 'https://report-only.test']],
            $cspHeader->getReportOnlyPolicies()
        );
    }

    /**
     * @magentoConfigFixture current_store csp/mode/storefront/report_only 0
     */
    public function testInspectPolicyCommandClassifiesMagentoScriptSrcValues(): void
    {
        $headers = $this->getMagentoCspHeaders();
        $scriptSrcValues = $this->fetchWithHeaders($headers)->getPolicies()['script-src'];

        $command = ObjectManager::getInstance()->create(
            InspectPolicyCommand::class,
            ['fetchCspHeader' => $this->createFetchCspHeader($headers)]
        );
        $commandTester = new CommandTester($command);
        $commandTester->execute(['policy' => 'script-src']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $expectedRows = array_map(fn (string $value) => [$this->getExpectedType($value), $value], $scriptSrcValues);
        $this->assertSame($expectedRows, $this->getRows($commandTester->getDisplay()));
    }

    private function getExpectedType(string $value): string
    {
        if (preg_match("/^'sha(256|384|512)-/", $value)) {
            return 'Hash';
        }

        return str_starts_with($value, "'") ? 'Generic' : 'Domain';
    }

    private function getRows(string $output): array
    {
        $rows = [];
        foreach (explode("\n", $output) as $line) {
            $line = trim($line, " \f\n\r\t\v\x00");
            if (!str_starts_with($line, '|')) {
                continue;
            }

            $rows[] = array_map(
                fn (string $cell) => trim($cell, " \f\n\r\t\v\x00"),
                explode('|', trim($line, '|'))
            );
        }

        return $rows;
    }

    private function assertPoliciesMatch(string|array $headerValue, CspHeader $cspHeader): void
    {
        $headerValue = implode(';', (array)$headerValue);
        $policies = $cspHeader->getPolicies();

        $this->assertArrayHasKey('default-src', $policies);
        $this->assertArrayHasKey('script-src', $policies);
        $this->assertContains("'self'", $policies['script-src']);

        foreach ($policies as $policyName => $policyValues) {
            $this->assertMatchesRegularExpression(
                '#(^|;)\s*' . preg_quote($policyName, '#') . '(\s|;|$)#',
                $headerValue
            );

            foreach ($policyValues as $policyValue) {
                $this->assertStringContainsString($policyValue, $headerValue);
            }
        }
    }

    private function getMagentoCspHeaders(): array
    {
        $this->dispatch('/');
        $response = $this->getResponse();
        $this->assertInstanceOf(HttpResponse::class, $response);
        ObjectManager::getInstance()->get(CspRendererInterface::class)->render($response);

        $headers = [];
        foreach ($response->getHeaders() as $header) {
            $name = $header->getFieldName();
            if (in_array(strtolower($name), ['content-security-policy', 'content-security-policy-report-only'])) {
                $headers[$name][] = $header->getFieldValue();
            }
        }

        return $headers;
    }

    private function fetchWithHeaders(array $headers): CspHeader
    {
        return $this->createFetchCspHeader($headers)->fetch('/');
    }

    private function createFetchCspHeader(array $headers): FetchCspHeader
    {
        $handlerStack = HandlerStack::create(new MockHandler([new Response(200, $headers)]));
        $clientFactory = $this->createMock(ClientFactory::class);
        $clientFactory->method('create')->willReturn(new Client(['handler' => $handlerStack]));

        return ObjectManager::getInstance()->create(FetchCspHeader::class, ['clientFactory' => $clientFactory]);
    }
}
