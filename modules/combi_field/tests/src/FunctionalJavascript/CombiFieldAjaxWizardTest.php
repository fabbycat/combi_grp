<?php

declare(strict_types=1);

namespace Drupal\Tests\combi_field\FunctionalJavascript;

use Drupal\Core\Url;
use Drupal\FunctionalJavascriptTests\WebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the admin field-type configuration and 3-step AJAX subfield modal.
 */
#[Group('combi_field')]
#[RunTestsInSeparateProcesses]
final class CombiFieldAjaxWizardTest extends WebDriverTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'block',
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

    $this->drupalPlaceBlock('local_actions_block');

    $admin = $this->drupalCreateUser([
      'administer combi_grp',
      'access content',
    ]);
    $this->drupalLogin($admin);
  }

  /**
   * Tests configuring allowed field types in UI and using the 3-step modal.
   */
  public function testConfigureAllowedTypesAndModalWizard(): void {
    $page = $this->getSession()->getPage();
    $assertSession = $this->assertSession();

    // 1. Enable 'string' and 'link' via the Allowed field types admin form.
    $this->drupalGet(Url::fromRoute('combi_field.settings_field_types'));
    $page->checkField('allowed_field_types[string]');
    $page->checkField('allowed_field_types[link]');
    $page->pressButton('Save configuration');
    $assertSession->pageTextContains('The configuration options have been saved.');

    // 2. Create a Combi field definition via the UI.
    $this->drupalGet(Url::fromRoute('entity.combi_field_type.add_form'));
    $page->fillField('label', 'Feature Card');
    $this->assertNotEmpty($assertSession->waitForElementVisible('css', '.machine-name-value'));
    $page->pressButton('Save and manage fields');

    $assertSession->pageTextContains('Saved the Feature Card Combi field.');

    // 3. Open the "+ Add subfield" modal dialog via AJAX.
    $page->clickLink('Add subfield');
    $modal = $assertSession->waitForElementVisible('css', '.ui-dialog');
    $this->assertNotNull($modal, 'The Add subfield AJAX modal dialog opened.');

    // Step 1: Press the "Plain text" category button.
    $modal->pressButton('Plain text');
    $assertSession->assertWaitOnAjaxRequest();

    // Re-fetch the modal after AJAX replacement.
    $modal = $assertSession->waitForElementVisible('css', '.ui-dialog');
    $this->assertNotNull($modal);

    // Step 2: Select "Short text" (Drupal 12) / "Text (plain)", fill label & machine name, then advance.
    $stringLabel = $modal->find('xpath', './/label[contains(normalize-space(.), "Short text") or contains(normalize-space(.), "Text (plain)")]');
    $this->assertNotNull($stringLabel, 'The Short text subfield radio label is visible.');
    $stringLabel->click();

    $modal->fillField('label', 'Card Title');
    $this->assertNotEmpty($modal->waitFor(5, static fn($el) => $el->find('css', '.machine-name-value')?->getText() === 'card_title'));

    $continueButton = $modal->find('css', '.ui-dialog-buttonpane button.button--primary') ?? $modal->findButton('Continue');
    $this->assertNotNull($continueButton);
    $continueButton->click();

    // Step 3: Verify storage/field settings step loads and save the subfield.
    $this->assertNotNull($assertSession->waitForText('Maximum length'));
    $saveButton = $modal->find('css', '.ui-dialog-buttonpane button.button--primary') ?? $modal->findButton('Save settings');
    $this->assertNotNull($saveButton);
    $saveButton->click();

    // 4. Verify the modal closed and the new subfield appears in the table.
    $assertSession->waitForElementRemoved('css', '.ui-dialog');
    $this->assertNotNull($assertSession->waitForText('Card Title'));
    $this->assertNotNull($assertSession->waitForText('card_title'));

  }
}
