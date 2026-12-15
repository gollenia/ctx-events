<?php

declare(strict_types=1);

namespace Contexis\Events\Person\Presentation;

use Contexis\Events\Media\Presentation\Resources\ImageResource;
use Contexis\Events\Person\Application\PersonDto;

/** Public event listings need a name and portrait, not contact details. */
final readonly class PersonSummaryResource implements \JsonSerializable
{
    public function __construct(private PersonDto $person) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            '@context' => 'https://schema.org/Person',
            '@type' => 'Person',
            'id' => $this->person->id,
            'honorificPrefix' => $this->person->honorificPrefix,
            'givenName' => $this->person->givenName,
            'familyName' => $this->person->familyName,
            'honorificSuffix' => $this->person->honorificSuffix,
            'image' => $this->person->image !== null ? ImageResource::fromDto($this->person->image) : null,
        ];
    }
}
