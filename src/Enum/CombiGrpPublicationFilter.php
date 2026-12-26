<?php

declare(strict_types=1);

namespace Drupal\combi_grp\Enum;

enum CombiGrpPublicationFilter: string {

  case PublishedOnly = 'published_only';
  case IncludeUnpublished = 'include_unpublished';

}
