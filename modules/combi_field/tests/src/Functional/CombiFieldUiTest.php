<?php

declare(strict_types=1);

namespace Drupal\Tests\combi_field\Functional;

use Drupal\Core\Url;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the Combi Field administrative UI, entity forms, and front-end display.
 */
#[Group('combi_field')]
#[RunTestsInSeparateProcesses]
final class CombiFieldUiTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'field',
    'field_ui',
    'text',
    'link',
    'combi_grp',
    'combi_field',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->drupalCreateContentType(['type' => 'article', 'name' => 'Article']);

    // Enable text_long and link subfields in Combi Field settings.
    $this->config('combi_field.settings')
      ->set('allowed_field_types', [
        'string' => 'string',
        'text_long' => 'text_long',
        'link' => 'link',
      ])
      ->save();
  }

  /**
   * Tests admin UI permissions, settings tabs, Combi field creation, and node rendering.
   */
  public function testCombiFieldUiWorkflow(): void {
    $assertSession = $this->assertSession();

    // 1. Anonymous users must be denied access to Combi Field admin pages.
    $this->drupalGet(Url::fromRoute('entity.combi_field_type.collection'));
    $assertSession->statusCodeEquals(403);

    $this->drupalGet(Url::fromRoute('combi_field.settings'));
    $assertSession->statusCodeEquals(403);

    // 2. Log in as an administrator with 'administer fields_in_fields'.
    $admin = $this->drupalCreateUser([
      'administer combi_grp',
      'administer content types',
      'administer node fields',
      'administer node form display',
      'administer node display',
      'create article content',
      'edit any article content',
      'access content',
    ]);

    $this->drupalLogin($admin);

    // 3. Verify all three settings tabs render cleanly.
    $this->drupalGet(Url::fromRoute('combi_field.settings'));
    $assertSession->statusCodeEquals(200);
    $assertSession->fieldExists('max_depth');

    $this->drupalGet(Url::fromRoute('combi_field.settings_bundles'));
    $assertSession->statusCodeEquals(200);
    $assertSession->pageTextContains('Article');

    $this->drupalGet(Url::fromRoute('combi_field.settings_field_types'));
    $assertSession->statusCodeEquals(200);
    $assertSession->checkboxChecked('allowed_field_types[string]');

    // 4. Create a new Combi field via the Add form UI.
    $this->drupalGet(Url::fromRoute('entity.combi_field_type.add_form'));

    $assertSession->statusCodeEquals(200);
    $this->submitForm([
      'label' => 'Promo Banner',
      'id' => 'promo_banner',
      'description' => 'Reusable promotional banner group.',
    ], 'Save and manage fields');

    // Sync the test runner container with config saved in the child HTTP process.
    $this->resetAll();
    $assertSession->addressEquals(Url::fromRoute('combi_field.manage_fields', ['combi_field_type' => 'promo_banner']));
    $assertSession->pageTextContains('Saved the Promo Banner Combi field.');

    // Sync the test runner container with config saved in the child HTTP process.
    $this->resetAll();

    // 5. Add subfields programmatically and verify the Manage fields,
    // Form display, and Display UI tables.
    /** @var \Drupal\combi_field\CombiFieldManagerInterface $manager */
    $manager = $this->container->get('combi_field.manager');
    $manager->addSubfield('promo_banner', 'heading', 'string', [
      'label' => 'Banner Heading',
      'required' => TRUE,
    ]);
    $manager->addSubfield('promo_banner', 'cta', 'link', [
      'label' => 'Banner Link',
    ]);

    $this->drupalGet(Url::fromRoute('combi_field.manage_fields', ['combi_field_type' => 'promo_banner']));
    $assertSession->statusCodeEquals(200);
    $assertSession->pageTextContains('Banner Heading');
    $assertSession->pageTextContains('Banner Link');

    $this->drupalGet(Url::fromRoute('combi_field.manage_form_display', ['combi_field_type' => 'promo_banner']));
    $assertSession->statusCodeEquals(200);
    $assertSession->pageTextContains('Banner Heading');

    $this->drupalGet(Url::fromRoute('combi_field.manage_display', ['combi_field_type' => 'promo_banner']));
    $assertSession->statusCodeEquals(200);
    $assertSession->pageTextContains('Banner Heading');

    // 6. Attach Promo Banner to the Article content type and create a node.
    $manager->attachToBundle('promo_banner', 'node', 'article', 'field_promo', 'Promo Banner');
    $this->resetAll();

    $this->drupalGet('/node/add/article');
    $assertSession->statusCodeEquals(200);
    $assertSession->fieldExists('field_promo[0][subfields][heading][0][value]');
    $assertSession->fieldExists('field_promo[0][subfields][cta][0][uri]');

    $this->submitForm([
      'title[0][value]' => 'Spring Launch',
      'field_promo[0][subfields][heading][0][value]' => 'Big Spring Sale',
      'field_promo[0][subfields][cta][0][uri]' => 'https://example.com/sale',
      'field_promo[0][subfields][cta][0][title]' => 'Shop Now',
    ], 'Save');

    // 7. Verify front-end node view renders the composite subfields.
    $assertSession->pageTextContains('Spring Launch');
    $assertSession->pageTextContains('Big Spring Sale');
    $assertSession->linkExists('Shop Now');
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    $manager = \Drupal::database()->transactionManager();
    $ref = new \ReflectionObject($manager);
    while ($ref && !$ref->hasProperty('postTransactionCallbacks')) {
      $ref = $ref->getParentClass();
    }
    if ($ref) {
      $prop = $ref->getProperty('postTransactionCallbacks');
      $prop->setValue($manager, []);
    }
    parent::tearDown();
  }

}
