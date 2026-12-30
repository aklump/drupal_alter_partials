<?php

declare(strict_types=1);

namespace Drupal\Tests\alter_partials\Unit;

use Drupal\alter_partials\Service\AlterPartials;
use Drupal\block\BlockInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Language\LanguageInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\TermInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\user\UserInterface;
use Drupal\views\ViewExecutable;

/**
 * Tests basic Alter Partials functionality at the Unit level.
 *
 * @group alter_partials
 * @coversDefaultClass \Drupal\alter_partials\Service\AlterPartials
 */
class AlterPartialsUnitTest extends UnitTestCase {

  /**
   * The mocked constructor arguments, keyed by service property name.
   *
   * @var \PHPUnit\Framework\MockObject\MockObject[]
   */
  protected array $args = [];

  /**
   * The service being tested.
   *
   * @var \Drupal\alter_partials\Service\AlterPartials
   */
  protected AlterPartials $service;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // The list of partials is kept in a static, which outlives each test.
    drupal_static_reset('getAllAvailablePartials');
    // The order must match the constructor of the service.
    $this->args = [
      'configFactory' => $this->createMock(ConfigFactoryInterface::class),
      'languageManager' => $this->createMock(LanguageManagerInterface::class),
      'entityTypeManager' => $this->createMock(EntityTypeManagerInterface::class),
      'moduleHandler' => $this->createMock(ModuleHandlerInterface::class),
      'cache' => $this->createMock(CacheBackendInterface::class),
      'fileSystem' => $this->createMock(FileSystemInterface::class),
    ];
    $this->service = new AlterPartials(...array_values($this->args));
  }

  /**
   * Provides data for testGetEntityTypeAndBundleByPartialFilename.
   *
   * @return array[]
   *   Each item has the expected entity type, expected bundle and filename.
   */
  public static function dataForTestGetEntityTypeAndBundleByPartialFilenameProvider(): array {
    return [
      'not a node, no bundle' => [
        'block',
        'block',
        '/path/to/block--default.inc',
      ],
      'node, no bundle' => ['node', NULL, '/path/to/node--default.inc'],
      'node with bundle' => [
        'node',
        'page',
        '/path/to/node--page--default.inc',
      ],
    ];
  }

  /**
   * Tests the entity type and bundle are read from the filename.
   *
   * @param string $expected_entity_type
   *   The expected entity type.
   * @param string|null $expected_bundle
   *   The expected bundle.
   * @param string $filename
   *   The path to the partial.
   *
   * @covers ::getEntityTypeAndBundleByPartialFilename
   * @dataProvider dataForTestGetEntityTypeAndBundleByPartialFilenameProvider
   */
  public function testGetEntityTypeAndBundleByPartialFilename(string $expected_entity_type, ?string $expected_bundle, string $filename): void {
    $this->assertSame(
      [$expected_entity_type, $expected_bundle],
      $this->service->getEntityTypeAndBundleByPartialFilename($filename)
    );
  }

  /**
   * Tests other modules are given the stack to alter.
   *
   * @covers ::getStack
   */
  public function testStackCanBeAltered(): void {
    $user = $this->createMock(UserInterface::class);
    $user->expects($this->once())->method('id')->willReturn(5);
    $build = ['#entity_type' => 'user', '#user' => $user];
    $this->args['moduleHandler']->expects($this->once())
      ->method('alter')
      ->with(
        'alter_partials_entity_stack',
        ['user--default', 'user--5--default'],
        $build + ['#entity' => $user]
      );
    $this->service->getStack($build);
  }

  /**
   * Tests an entity type without special handling, passed as #entity.
   *
   * @covers ::getStack
   */
  public function testGetStackHandlesRandomEntityCorrectly(): void {
    $random_entity = $this->createMock(EntityInterface::class);
    $random_entity->expects($this->once())->method('id')->willReturn('eyedee');
    $random_entity->expects($this->once())
      ->method('bundle')
      ->willReturn('lorem');
    $build = [
      '#entity_type' => 'random',
      '#entity' => $random_entity,
    ];
    $this->assertSame([
      'random--default',
      'random--lorem--default',
      'random--eyedee--default',
    ], $this->service->getStack($build));
  }

  /**
   * Tests an empty build has an empty stack.
   *
   * @covers ::getStack
   */
  public function testGetStackHandlesEmptyBuildCorrectly(): void {
    $this->assertSame([], $this->service->getStack([]));
  }

  /**
   * Tests a build that has no entity.
   *
   * @covers ::getStack
   */
  public function testGetStackHandlesNonEntityCorrectly(): void {
    $build = [
      '#alter_partials_type' => 'alpha',
      '#alter_partials_category' => 'bravo',
      '#alter_partials_version' => 'charlie',
    ];
    $this->assertSame([
      'alpha--bravo',
      'alpha--charlie',
      'alpha--bravo--charlie',
    ], $this->service->getStack($build));
  }

  /**
   * Tests a block uses its bundle, and not #plugin_id, in the filenames.
   *
   * @covers ::getStack
   */
  public function testGetStackHandlesBlockCorrectly(): void {
    $block = $this->createMock(BlockInterface::class);
    $block->expects($this->once())
      ->method('id')
      ->willReturn('bartik_page_title');
    // Entities without bundles return their entity type ID.
    $block->expects($this->once())->method('bundle')->willReturn('block');
    $build = [
      '#entity_type' => 'block',
      '#block' => $block,
      '#plugin_id' => 'page_title_block',
      '#view_mode' => 'teaser',
    ];
    $this->assertSame([
      'block--teaser',
      'block--default',
      'block--block--teaser',
      'block--block--default',
      'block--bartik-page-title--teaser',
      'block--bartik-page-title--default',
    ], $this->service->getStack($build));
  }

  /**
   * Tests a taxonomy term, which is found in the name element.
   *
   * @covers ::getStack
   */
  public function testGetStackHandlesTaxonomyTermCorrectly(): void {
    $term = $this->createMock(TermInterface::class);
    $term->expects($this->once())->method('id')->willReturn(814);
    $term->expects($this->never())->method('bundle');
    $build = [
      '#entity_type' => 'taxonomy_term',
      'name' => ['#object' => $term],
      '#view_mode' => 'teaser',
    ];
    $this->assertSame([
      'taxonomy-term--teaser',
      'taxonomy-term--default',
      'taxonomy-term--814--teaser',
      'taxonomy-term--814--default',
    ], $this->service->getStack($build));
  }

  /**
   * Tests a user.
   *
   * @covers ::getStack
   */
  public function testGetStackHandlesUserCorrectly(): void {
    $user = $this->createMock(UserInterface::class);
    $user->expects($this->once())->method('id')->willReturn(55);
    $user->expects($this->never())->method('bundle');
    $build = [
      '#entity_type' => 'user',
      '#user' => $user,
      '#view_mode' => 'full',
    ];
    $this->assertSame([
      'user--full',
      'user--default',
      'user--55--full',
      'user--55--default',
    ], $this->service->getStack($build));
  }

  /**
   * Tests a node uses its type in the filenames.
   *
   * @covers ::getStack
   */
  public function testGetStackHandlesNodeCorrectly(): void {
    $build = [
      '#entity_type' => 'node',
      '#node' => $this->createPersonNode(),
    ];
    $this->assertSame([
      'node--default',
      'node--person--default',
      'node--123--default',
    ], $this->service->getStack($build));
  }

  /**
   * Tests duplicates are removed and underscores become hyphens.
   *
   * @covers ::getStack
   */
  public function testGetStackHandlesDuplicatesAndUnderscores(): void {
    $service = $this->getMockBuilder(AlterPartials::class)
      ->setConstructorArgs(array_values($this->args))
      ->onlyMethods(['getFilenameStack'])
      ->getMock();
    $service->expects($this->once())
      ->method('getFilenameStack')
      ->with('node', 'person', 'default', 123)
      ->willReturn(['alpha_bravo', 'alpha_bravo', 'charlie-two']);
    $build = [
      '#entity_type' => 'node',
      '#node' => $this->createPersonNode(),
    ];
    $this->assertSame(['alpha-bravo', 'charlie-two'], $service->getStack($build));
  }

  /**
   * Tests the variables given to every partial.
   *
   * @covers ::addGlobalVars
   */
  public function testAddGlobalVars(): void {
    $language = $this->createMock(LanguageInterface::class);
    $language->method('getId')->willReturn('en');
    $this->args['languageManager']->method('getDefaultLanguage')
      ->willReturn($language);

    $vars = ['lorem' => 'ipsum', 'node' => 'dolar'];
    $build = [
      '#alpha' => 'a',
      '#bravo' => 'b',
      'charlie' => 'c',
    ];
    $this->service->addGlobalVars($vars, $build);
    $this->assertSame($build, $vars['original']);
    $this->assertSame($build, $vars['build']);
    $this->assertSame(['charlie' => 'c'], $vars['elements']);
    $this->assertSame(['#alpha' => 'a', '#bravo' => 'b'], $vars['properties']);
    $this->assertSame('en', $vars['lang']);
    $this->assertSame('ipsum', $vars['lorem']);
  }

  /**
   * Tests the entity variables given to every partial of an entity.
   *
   * @covers ::addGlobalVars
   */
  public function testAddGlobalVarsAddsEntityVars(): void {
    $user = $this->createMock(UserInterface::class);
    $user->method('id')->willReturn(55);
    $vars = [];
    $this->service->addGlobalVars($vars, [
      '#entity_type' => 'user',
      '#entity' => $user,
      '#language' => 'en',
      '#view_mode' => 'full',
    ]);
    $this->assertSame('user', $vars['entity_type_id']);
    $this->assertSame($user, $vars['user']);
    $this->assertSame($user, $vars['entity']);
    $this->assertSame(55, $vars['entity_id']);
    $this->assertSame('full', $vars['view_mode']);
  }

  /**
   * Tests cached partials are used without searching for them again.
   *
   * @covers ::getAllAvailablePartials
   */
  public function testGetAllAvailablePartialsReadsFromCache(): void {
    $partials = ['node--default' => 'path/to/node--default.inc'];
    $this->enableCaching();
    $this->args['cache']->expects($this->once())
      ->method('get')
      ->with('alter_partials:partials')
      ->willReturn((object) ['data' => $partials]);
    $this->args['cache']->expects($this->never())->method('set');
    $this->args['fileSystem']->expects($this->never())
      ->method('scanDirectory');
    $this->assertSame($partials, $this->service->getAllAvailablePartials());
  }

  /**
   * Tests partials are searched for, then cached, when the cache is empty.
   *
   * @covers ::getAllAvailablePartials
   */
  public function testGetAllAvailablePartialsWritesToCache(): void {
    $partials = ['node--default' => 'path/to/node--default.inc'];
    $this->enableCaching();
    $this->args['cache']->expects($this->once())
      ->method('get')
      ->with('alter_partials:partials')
      ->willReturn(FALSE);
    $this->args['moduleHandler']->method('invokeAll')
      ->with('alter_partials_info')
      ->willReturn(['directory' => ['theme' => ['path/to']]]);
    $this->args['fileSystem']->expects($this->once())
      ->method('scanDirectory')
      ->with('path/to')
      ->willReturn(['path/to/node--default.inc' => (object) []]);
    $this->args['cache']->expects($this->once())
      ->method('set')
      ->with('alter_partials:partials', $partials, Cache::PERMANENT);
    $this->assertSame($partials, $this->service->getAllAvailablePartials());
  }

  /**
   * Tests the variables given to node partials.
   *
   * @covers ::addNodeVars
   */
  public function testAddNodeVars(): void {
    $language = $this->createMock(LanguageInterface::class);
    $node = $this->createMock(NodeInterface::class);
    $node->expects($this->once())->method('language')->willReturn($language);
    $vars = ['lorem' => 'ipsum', 'node' => 'dolar'];
    $this->service->addNodeVars($vars, $node);
    $this->assertSame($node, $vars['node']);
    $this->assertSame($node, $vars['entity']);
    $this->assertSame($language, $vars['lang']);
    $this->assertSame('ipsum', $vars['lorem']);
  }

  /**
   * Tests the variables given to view partials.
   *
   * @covers ::addViewVars
   */
  public function testAddViewVarsWorksAsExpected(): void {
    $view = $this->createMock(ViewExecutable::class);
    $view->expects($this->once())->method('id')->willReturn('footer');
    $view->current_display = 'default';
    $vars = ['lorem' => 'ipsum', 'view' => 'dolar'];
    $this->service->addViewVars($vars, $view);
    $this->assertSame($view, $vars['view']);
    $this->assertSame('footer', $vars['name']);
    $this->assertSame('default', $vars['display_id']);
    $this->assertSame('ipsum', $vars['lorem']);
  }

  /**
   * Tests each constructor argument is set on its own property.
   *
   * @covers ::__construct
   */
  public function testConstruct(): void {
    foreach ($this->args as $property_name => $argument) {
      $property = new \ReflectionProperty(AlterPartials::class, $property_name);
      $property->setAccessible(TRUE);
      $this->assertSame($argument, $property->getValue($this->service), $property_name);
    }
  }

  /**
   * Turns on the module's cache setting.
   */
  protected function enableCaching(): void {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->with('cache')->willReturn(TRUE);
    $this->args['configFactory']->method('get')
      ->with('alter_partials.settings')
      ->willReturn($config);
  }

  /**
   * Creates a mocked node of type "person", with the ID 123.
   *
   * @return \Drupal\node\NodeInterface
   *   The node, which expects its ID and type to be read once each.
   */
  protected function createPersonNode(): NodeInterface {
    $node = $this->createMock(NodeInterface::class);
    $node->expects($this->once())->method('id')->willReturn(123);
    $node->expects($this->once())->method('getType')->willReturn('person');

    return $node;
  }

}
