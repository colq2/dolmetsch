<?php

use colq2\Dolmetsch\TranslationManager;
use Illuminate\Support\Facades\File;

/**
 * A flat domain keeps Laravel's "the sentence is the key" convention: every key sits
 * at the top level of the JSON file and may contain dots, which must never be read as
 * nesting.
 */
beforeEach(function (): void {
    $this->tempDir = sys_get_temp_dir().'/dolmetsch-flat-test-'.uniqid();
    mkdir($this->tempDir, 0755, true);

    file_put_contents("{$this->tempDir}/de.json", json_encode([
        'Bitte wählen Sie eine Firma.' => 'Bitte wählen Sie eine Firma.',
        'Speichern' => 'Speichern',
        'z. B. Messe' => 'z. B. Messe',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    file_put_contents("{$this->tempDir}/en.json", json_encode([
        'Bitte wählen Sie eine Firma.' => 'Please pick a company.',
        'Speichern' => 'Save',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    config()->set('dolmetsch', [
        'main_locale' => 'de',
        'domains' => [
            'app' => [
                'driver' => 'json',
                'path' => $this->tempDir,
                'flat' => true,
                'indent' => 4,
                'locales' => ['de' => 'de', 'en' => 'en'],
            ],
        ],
    ]);

    $this->manager = new TranslationManager;
    $this->read = fn (string $locale): array => json_decode((string) file_get_contents("{$this->tempDir}/{$locale}.json"), true);
});

afterEach(function (): void {
    File::deleteDirectory($this->tempDir);
});

it('adds a key containing dots as one top-level entry', function (): void {
    $this->manager->add('app', 'Der Lead ist angelegt. Weiter zur Akte.', [
        'de' => 'Der Lead ist angelegt. Weiter zur Akte.',
        'en' => 'The lead has been created. Continue to the record.',
    ]);

    expect(($this->read)('en'))->toHaveKey('Der Lead ist angelegt. Weiter zur Akte.', 'The lead has been created. Continue to the record.')
        ->and(($this->read)('de'))->toHaveCount(4)
        ->and($this->manager->exists('app', 'Der Lead ist angelegt. Weiter zur Akte.'))->toBeTrue();
});

it('reads and updates a key containing dots without touching its neighbours', function (): void {
    expect($this->manager->get('app', 'Bitte wählen Sie eine Firma.')['values'])
        ->toBe(['de' => 'Bitte wählen Sie eine Firma.', 'en' => 'Please pick a company.']);

    $this->manager->update('app', 'Bitte wählen Sie eine Firma.', ['en' => 'Please choose a company.']);

    expect(($this->read)('en'))->toBe([
        'Bitte wählen Sie eine Firma.' => 'Please choose a company.',
        'Speichern' => 'Save',
    ]);
});

it('does not mistake the first sentence of a key for a group', function (): void {
    expect($this->manager->exists('app', 'Bitte wählen Sie eine Firma'))->toBeFalse()
        ->and(fn () => $this->manager->get('app', 'z'))->toThrow(InvalidArgumentException::class);
});

it('searches flat keys by text and by key', function (): void {
    expect($this->manager->search('messe', 'text')['items'])
        ->toBe([['domain' => 'app', 'path' => 'z. B. Messe', 'value' => 'z. B. Messe']])
        ->and($this->manager->search('firma.', 'key')['total'])->toBe(1);
});

it('moves and deletes a key containing dots in every locale that has it', function (): void {
    $moved = $this->manager->move('app', 'Bitte wählen Sie eine Firma.', 'Bitte eine Firma wählen.');

    expect($moved['locales'])->toBe(['de', 'en'])
        ->and(($this->read)('en'))->toBe(['Speichern' => 'Save', 'Bitte eine Firma wählen.' => 'Please pick a company.']);

    $deleted = $this->manager->delete('app', 'z. B. Messe');

    expect($deleted['locales'])->toBe(['de'])
        ->and(($this->read)('de'))->not->toHaveKey('z. B. Messe')
        ->and(($this->read)('de'))->not->toHaveKey('z');
});

it('writes the file with the configured indent', function (): void {
    $this->manager->update('app', 'Speichern', ['en' => 'Save']);

    expect(file_get_contents("{$this->tempDir}/en.json"))
        ->toBe("{\n    \"Bitte wählen Sie eine Firma.\": \"Please pick a company.\",\n    \"Speichern\": \"Save\"\n}\n");
});

it('rejects the flat option on a php domain', function (): void {
    config()->set('dolmetsch.domains.app.driver', 'php');

    expect(fn () => $this->manager->exists('app', 'Speichern'))
        ->toThrow(InvalidArgumentException::class, "The 'flat' option is only supported by the 'json' driver.");
});
