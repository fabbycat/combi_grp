<?php

declare(strict_types=1);

namespace Drupal\combi_grp_tokens\Hook;

use Drupal\combi_grp\Contract\CombiGrpItemInterface;
use Drupal\combi_grp\Contract\CombiGrpTokenResolverInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Utility\Token;
use Drupal\token\TokenEntityMapperInterface;

/**
 * @SuppressWarnings(PHPMD.CamelCaseNamespace)
 */
final readonly class CombiGrpTokensHooks {

  public function __construct(
    private CombiGrpTokenResolverInterface $tokenResolver,
    private Token $tokenService,
    private TokenEntityMapperInterface $tokenEntityMapper,
    private EntityFieldManagerInterface $entityFieldManager,
  ) {}

  /**
 *
 */
  #[Hook('token_info')]
  public function tokenInfo(): array {
    return [
      'types' => [
        'combi_grp' => [
          'name' => new TranslatableMarkup('Combi Group'),
          'description' => new TranslatableMarkup('Tokens for hierarchical Combi Group items and nested subgroups.'),
          'needs-data' => 'combi_grp',
        ],
      ],
      'tokens' => [
        'combi_grp' => $this->tokenResolver->getStandardTokenDefinitions(),
      ],
    ];
  }

  /**
 *
 */
  #[Hook('token_info_alter')]
  public function tokenInfoAlter(array &$info): void {
    foreach ($this->entityFieldManager->getFieldMap() as $entityTypeId => $fields) {
      $tokenType = $this->tokenEntityMapper->getTokenTypeForEntityType($entityTypeId);
      if ($tokenType && isset($info['tokens'][$tokenType])) {
        $this->attachCombiGrpFieldTypes($info['tokens'][$tokenType], $fields);
      }
    }
  }

  /**
 *
 */
  #[Hook('tokens')]
  public function tokens(string $type, array $tokens, array $data, array $options, BubbleableMetadata $bubbleableMetadata): array {
    if ($type === 'combi_grp' && isset($data['combi_grp']) && $data['combi_grp'] instanceof CombiGrpItemInterface) {
      return $this->tokenResolver->resolvePrefixedTokens($data['combi_grp'], $tokens, $options, $bubbleableMetadata);
    }

    $entityTypeId = $this->tokenEntityMapper->getEntityTypeForTokenType($type);
    $host = $entityTypeId ? ($data[$entityTypeId] ?? $data[$type] ?? NULL) : ($data[$type] ?? NULL);

    return $host instanceof FieldableEntityInterface
      ? $this->resolveHostTokens($host, $tokens, $options, $bubbleableMetadata)
      : [];
  }

  /**
   *
   */
  private function attachCombiGrpFieldTypes(array &$tokenInfo, array $fields): void {
    foreach ($fields as $fieldName => $fieldInfo) {
      $fieldType = (string) ($fieldInfo['type'] ?? '');
      if (str_starts_with($fieldType, 'combi_grp_ref') && isset($tokenInfo[$fieldName])) {
        $tokenInfo[$fieldName]['type'] = 'combi_grp';
        $tokenInfo[$fieldName]['module'] = 'combi_grp_tokens';
      }
    }
  }

  /**
   *
   */
  private function resolveHostTokens(
    FieldableEntityInterface $host,
    array $tokens,
    array $options,
    BubbleableMetadata $bubbleableMetadata,
  ): array {
    $replacements = [];
    foreach ($host->getFieldDefinitions() as $fieldName => $definition) {
      if (!str_starts_with($definition->getType(), 'combi_grp_ref')) {
        continue;
      }

      $name = (string) $fieldName;
      $fieldTokens = $this->tokenService->findWithPrefix($tokens, $name);
      if ($fieldTokens !== []) {
        $replacements += $this->tokenResolver->resolveHostFieldTokens($host, $name, $fieldTokens, $options, $bubbleableMetadata);
      }
    }

    return $replacements;
  }

}
