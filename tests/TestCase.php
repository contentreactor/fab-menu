<?php
declare(strict_types=1);

namespace ContentReactor\FabMenu\Tests;

use ContentReactor\FabMenu\Plugin;
use Craft;
use markhuot\craftpest\test\TestCase as CraftPestTestCase;
use ReflectionProperty;
use yii\base\Event;
use yii\caching\ArrayCache;
use yii\queue\Queue;

class TestCase extends CraftPestTestCase
{
	/**
	 * @var callable|null The error handler the test runner had in place before this test put its own on top
	 */
	private $outerErrorHandler = null;

	protected function setUp(): void
	{
		// The file cache reports each miss as a warning, and nothing cached should outlive a test anyway
		if (!Craft::$app->getCache() instanceof ArrayCache) {
			Craft::$app->set('cache', new ArrayCache());
		}

		// Craft Pest only installs Craft itself. The plugin is installed before the test's transaction begins,
		// as its migration can't be rolled back, and the project config is saved like it would be at the end of a request.
		$plugins = Craft::$app->getPlugins();

		if (!$plugins->isPluginInstalled(Plugin::HANDLE)) {
			$plugins->installPlugin(Plugin::HANDLE);
			Craft::$app->getProjectConfig()->saveModifiedConfigData();
		}

		// Migrations added since the test database installed the plugin
		$plugin = Plugin::getInstance();

		if ($plugins->isPluginUpdatePending($plugin)) {
			$plugin->getMigrator()->up();
			$plugins->updatePluginVersionInfo($plugin);
			Craft::$app->getProjectConfig()->saveModifiedConfigData();
		}

		// Tests run on the Pro edition, which has every feature. Tests of the Lite edition switch with useEdition().
		$plugin->edition = Plugin::EDITION_PRO;

		parent::setUp();

		// Craft's own control panel templates raise deprecations of Twig's, which nothing here can do anything about.
		// phpunit.xml.dist tells PHPUnit to ignore deprecations that aren't the plugin's, but Pest's printer doesn't go
		// by that, and would mark every test that opens a control panel screen as deprecated. So they stop here, unless
		// they name the plugin, as Twig's do for the plugin's own templates.
		$this->outerErrorHandler = set_error_handler(function(int $level, string $message, string $file = '', int $line = 0): bool {
			if ($level === E_USER_DEPRECATED && !str_contains($message, Plugin::HANDLE)) {
				return true;
			}

			return $this->outerErrorHandler !== null && ($this->outerErrorHandler)($level, $message, $file, $line);
		});
	}

	protected function tearDown(): void
	{
		restore_error_handler();
		$this->outerErrorHandler = null;

		parent::tearDown();

		// Craft Pest's Queues trait registers a class-level handler in setUpQueues() and never detaches it. Its closure
		// holds the test instance, so each test's objects would be kept alive for the rest of the run.
		Event::off(Queue::class, Queue::EVENT_BEFORE_EXEC);

		// Craft keeps a change set for every project config write and replays all of them at the end of the request,
		// which for a test run is the end of the suite. Dropping them per test stops configuration from tests whose
		// transactions were rolled back being written into the test database.
		$projectConfig = Craft::$app->getProjectConfig();
		(new ReflectionProperty($projectConfig, '_appliedChanges'))->setValue($projectConfig, []);
	}

	/**
	 * Craft Pest ends a benchmark after every test, which recalculates the timings of every message logged in the
	 * process so far. Nothing here starts a benchmark, so it's work that grows with each test and nothing reads.
	 * A method on the class takes precedence over the trait's, so this skips it.
	 */
	public function tearDownBenchmark(): void
	{
	}
}
