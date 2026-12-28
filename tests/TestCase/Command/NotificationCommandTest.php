<?php
declare(strict_types=1);

namespace Crustum\Notification\Test\TestCase\Command;

use Bake\BakePlugin;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOutput;
use Cake\Core\Plugin;
use Cake\TestSuite\TestCase;
use Crustum\Notification\Command\NotificationCommand;
use JMac\Testing\Double;
use JMac\Testing\Integrations\PHPUnit\VerifiesDoubles;
use ReflectionClass;

/**
 * NotificationCommand Test Case
 */
class NotificationCommandTest extends TestCase
{
    use VerifiesDoubles;

    /**
     * Set up test case
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
    }

    /**
     * Test defaultName returns correct command name
     *
     * @return void
     */
    public function testDefaultNameReturnsCorrectCommandName(): void
    {
        $this->assertEquals('bake notification', NotificationCommand::defaultName());
    }

    /**
     * Test name returns correct name
     *
     * @return void
     */
    public function testNameReturnsCorrectName(): void
    {
        $command = new NotificationCommand();
        $this->assertEquals('notification', $command->name());
    }

    /**
     * Test getNotificationNameFromClass removes Notification suffix
     *
     * @return void
     */
    public function testGetNotificationNameFromClassRemovesSuffix(): void
    {
        $command = new NotificationCommand();
        $reflection = new ReflectionClass($command);
        $method = $reflection->getMethod('getNotificationNameFromClass');

        $result = $method->invoke($command, 'UserMentionedNotification');
        $this->assertEquals('User Mentioned', $result);
    }

    /**
     * Test getNotificationNameFromClass handles underscore names
     *
     * @return void
     */
    public function testGetNotificationNameFromClassHandlesUnderscoreNames(): void
    {
        $command = new NotificationCommand();
        $reflection = new ReflectionClass($command);
        $method = $reflection->getMethod('getNotificationNameFromClass');

        $result = $method->invoke($command, 'OrderShippedNotification');
        $this->assertEquals('Order Shipped', $result);
    }

    /**
     * Test getAvailableChannels returns builtin channels
     *
     * @return void
     */
    public function testGetAvailableChannelsReturnsBuiltinChannels(): void
    {
        $command = new NotificationCommand();
        $reflection = new ReflectionClass($command);
        $method = $reflection->getMethod('getAvailableChannels');

        $result = $method->invoke($command);

        $this->assertArrayHasKey('database', $result);
        $this->assertArrayHasKey('mail', $result);
        $this->assertTrue($result['database']['builtin']);
        $this->assertTrue($result['mail']['builtin']);
    }

    /**
     * Test getSelectedChannels with channels option
     *
     * @return void
     */
    public function testGetSelectedChannelsWithChannelsOption(): void
    {
        $command = new NotificationCommand();
        $args = new Arguments([], ['channels' => 'database,mail'], []);
        $io = Double::for(ConsoleIo::class);
        $command->setArgs($args);
        $command->setIo($io);

        $reflection = new ReflectionClass($command);
        $method = $reflection->getMethod('getSelectedChannels');

        $result = $method->invoke($command);

        $this->assertContains('database', $result);
        $this->assertContains('mail', $result);
    }

    /**
     * Test getSelectedChannels with all option
     *
     * @return void
     */
    public function testGetSelectedChannelsWithAllOption(): void
    {
        $command = new NotificationCommand();
        $args = new Arguments([], ['channels' => 'all'], []);
        $io = Double::for(ConsoleIo::class);
        $command->setArgs($args);
        $command->setIo($io);

        $reflection = new ReflectionClass($command);
        $method = $reflection->getMethod('getSelectedChannels');

        $result = $method->invoke($command);

        $this->assertContains('database', $result);
        $this->assertContains('mail', $result);
    }

    /**
     * Test findChannelTemplate returns null for builtin channels
     *
     * @return void
     */
    public function testFindChannelTemplateReturnsNullForBuiltinChannels(): void
    {
        $command = new NotificationCommand();
        $reflection = new ReflectionClass($command);
        $method = $reflection->getMethod('findChannelTemplate');

        $result = $method->invoke($command, 'database');
        $this->assertNull($result);

        $result = $method->invoke($command, 'mail');
        $this->assertNull($result);
    }

    /**
     * Test findChannelImports returns empty array for builtin channels
     *
     * @return void
     */
    public function testFindChannelImportsReturnsEmptyArrayForBuiltinChannels(): void
    {
        $command = new NotificationCommand();
        $reflection = new ReflectionClass($command);
        $method = $reflection->getMethod('findChannelImports');

        $result = $method->invoke($command, 'database');
        $this->assertIsArray($result);
        $this->assertEmpty($result);

        $result = $method->invoke($command, 'mail');
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    /**
     * Test discoverChannelData includes builtin channels
     *
     * @return void
     */
    public function testDiscoverChannelDataIncludesBuiltinChannels(): void
    {
        $command = new NotificationCommand();
        $reflection = new ReflectionClass($command);
        $method = $reflection->getMethod('discoverChannelData');

        $result = $method->invoke($command, ['database', 'mail']);

        $this->assertArrayHasKey('database', $result);
        $this->assertArrayHasKey('mail', $result);
    }

    /**
     * Test buildOptionParser sets description
     *
     * @return void
     */
    public function testBuildOptionParserSetsDescription(): void
    {
        $command = new NotificationCommand();
        $parser = $command->getOptionParser();

        $this->assertStringContainsString('Bake a Notification class', $parser->getDescription());
    }

    /**
     * Test buildOptionParser adds channels option
     *
     * @return void
     */
    public function testBuildOptionParserAddsChannelsOption(): void
    {
        $command = new NotificationCommand();
        $parser = $command->getOptionParser();
        $options = $parser->options();

        $this->assertArrayHasKey('channels', $options);
    }

    /**
     * Test pathFragment is set correctly
     *
     * @return void
     */
    public function testPathFragmentIsSetCorrectly(): void
    {
        $command = new NotificationCommand();
        $this->assertEquals('Notification/', $command->pathFragment);
    }

    /**
     * Test execute returns error when name is empty
     *
     * @return void
     */
    public function testExecuteReturnsErrorWhenNameIsEmpty(): void
    {
        $command = new NotificationCommand();
        $args = new Arguments([], [], []);
        $io = Double::for(ConsoleIo::class);

        $io->expects('error')
            ->with('<error>You must provide a notification name.</error>')
            ->times(1);

        $io->expects('out')
            ->with('Example: bin/cake bake notification UserMentioned')
            ->times(1);

        $command->setArgs($args);
        $command->setIo($io);

        $result = $command->execute();

        $this->assertEquals(NotificationCommand::CODE_ERROR, $result);
    }

    /**
     * Execute generates the notification class file end to end.
     *
     * @return void
     */
    public function testExecuteGeneratesNotificationFile(): void
    {
        $command = new NotificationCommand();
        $args = new Arguments(['BakeE2eProbe'], ['channels' => 'database,mail'], []);
        $io = new ConsoleIo(new ConsoleOutput('php://memory'), new ConsoleOutput('php://memory'));

        $file = APP . 'Notification' . DS . 'BakeE2eProbeNotification.php';
        $addedBake = false;

        try {
            if (!Plugin::isLoaded('Bake')) {
                Plugin::getCollection()->add(new BakePlugin());
                $addedBake = true;
            }

            $command->setArgs($args);
            $command->setIo($io);
            $result = $command->execute();

            $this->assertEquals(NotificationCommand::CODE_SUCCESS, $result);
            $this->assertFileExists($file);
            $content = (string)file_get_contents($file);
            $this->assertStringContainsString('class BakeE2eProbeNotification extends Notification', $content);
            $this->assertStringContainsString("return ['database', 'mail'];", $content);
            $this->assertStringContainsString('function toDatabase', $content);
            $this->assertStringContainsString('function toMail', $content);
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
            if ($addedBake) {
                Plugin::getCollection()->remove('Bake');
            }
        }
    }

    /**
     * Unknown channels are warned about and excluded from generation.
     *
     * @return void
     */
    public function testExecuteSkipsUnknownChannelsWithWarning(): void
    {
        $command = new NotificationCommand();
        $args = new Arguments(['BakeE2eProbe'], ['channels' => 'bogus,mail'], []);
        $errFile = tempnam(sys_get_temp_dir(), 'bakeerr');
        $this->assertIsString($errFile);
        $io = new ConsoleIo(
            new ConsoleOutput('php://memory'),
            new ConsoleOutput('file://' . $errFile),
        );

        $file = APP . 'Notification' . DS . 'BakeE2eProbeNotification.php';
        $addedBake = false;

        try {
            if (!Plugin::isLoaded('Bake')) {
                Plugin::getCollection()->add(new BakePlugin());
                $addedBake = true;
            }

            $command->setArgs($args);
            $command->setIo($io);
            $result = $command->execute();

            $this->assertEquals(NotificationCommand::CODE_SUCCESS, $result);
            $this->assertFileExists($file);
            $content = (string)file_get_contents($file);
            $this->assertStringContainsString("return ['mail'];", $content);
            $this->assertStringNotContainsString('bogus', $content);
            $this->assertStringContainsString('bogus', (string)file_get_contents($errFile));
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
            if ($addedBake) {
                Plugin::getCollection()->remove('Bake');
            }
            if (is_file($errFile)) {
                unlink($errFile);
            }
        }
    }
}
