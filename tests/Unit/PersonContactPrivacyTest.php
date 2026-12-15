<?php

declare(strict_types=1);

use Contexis\Events\Event\Application\DTOs\EventResponse;
use Contexis\Events\Event\Presentation\Resources\EventIncludeResource;
use Contexis\Events\Person\Application\PersonDto;
use Contexis\Events\Person\Presentation\PersonResource;
use Contexis\Events\Shared\Domain\ValueObjects\Email;
use Tests\Support\FakeEventFactory;

test('person REST endpoints require an authorised editor', function () {
    $process = proc_open([PHP_BINARY, dirname(__DIR__) . '/Fixtures/person-rest-permissions.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    expect($process)->not->toBeFalse();
    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    expect(proc_close($process))->toBe(0, $output);
});

test('event API person summaries omit contact data without changing the full person details', function () {
    $person = new PersonDto(
        id: 1, givenName: 'Alex', familyName: 'Example', honorificSuffix: null, honorificPrefix: null,
        email: new Email('alex@example.test'), telephone: '+431234', sameAs: ['mailto:alex@example.test'],
        jobTitle: null, worksFor: null,
    );
    $event = EventResponse::fromDomainModel(FakeEventFactory::create(44), personDto: $person);
    $summary = EventIncludeResource::fromDto($event)->person->jsonSerialize();
    $full = (new PersonResource($person))->jsonSerialize();

    expect($summary)->toHaveKey('givenName', 'Alex')
        ->not->toHaveKeys(['email', 'telephone', 'sameAs'])
        ->and($full['email'])->toBe('alex@example.test')
        ->and($full['telephone'])->toBe('+431234')
        ->and($event->personDto->email->toString())->toBe('alex@example.test');
});
