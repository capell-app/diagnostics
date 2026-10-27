<?php

declare(strict_types=1);

use Capell\Admin\Testing\Filament\ReadsRawSchemaComponents;
use Capell\Diagnostics\Filament\Pages\Tables\QueueHealthTable;
use Capell\Tests\Support\SchemaStateHarness;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Tables\Filters\Filter;
use Illuminate\Translation\Translator;
use PHPUnit\Framework\Assert;

it('exposes translated helpers for the listed form fields', function (Closure $buildSchema, array $expected): void {
    $translator = resolve(Translator::class);
    $lines = [];

    foreach ($expected as $key) {
        $translationKey = 'capell-diagnostics::helpers.' . $key;
        $translation = $translator->get($translationKey, locale: 'en');
        Assert::assertIsString($translation);
        Assert::assertNotSame($translationKey, $translation);
        Assert::assertNotSame('', trim($translation));
        $lines['helpers.' . $key] = 'Translated guidance: ' . $key;
    }

    $translator->addLines($lines, 'helper-test', 'capell-diagnostics');
    $originalLocale = $translator->getLocale();
    $translator->setLocale('helper-test');

    try {
        $schema = $buildSchema(Schema::make(new SchemaStateHarness));
        $fields = flattenDiagnosticsHelperFields($schema->getComponents(withHidden: true));

        foreach ($expected as $name => $key) {
            $matchingFields = array_filter($fields, static fn (Field $field): bool => $field->getName() === $name);
            Assert::assertNotEmpty($matchingFields, "Missing field [{$name}].");

            foreach ($matchingFields as $field) {
                // Mount nested repeater fields without requiring a saved repeater item.
                Schema::make(new SchemaStateHarness)->components([$field])->getComponents(withHidden: true);
                $helpers = $field->getChildSchema('below_content')?->getComponents(withHidden: true) ?? [];
                Assert::assertCount(1, $helpers, "Missing helper for [{$name}].");
                Assert::assertInstanceOf(Text::class, $helpers[0]);
                Assert::assertSame('Translated guidance: ' . $key, $helpers[0]->getContent());
            }
        }
    } finally {
        $translator->setLocale($originalLocale);
    }
})->with([
    'QueueHealthTable' => [
        static function (Schema $schema): Schema {
            $filters = new ReflectionMethod(QueueHealthTable::class, 'filters')->invoke(null);
            Assert::assertIsArray($filters);
            Assert::assertArrayHasKey(2, $filters);
            Assert::assertArrayHasKey(3, $filters);
            $dates = $filters[2];
            $job = $filters[3];
            Assert::assertInstanceOf(Filter::class, $dates);
            Assert::assertInstanceOf(Filter::class, $job);
            Assert::assertSame('date_range', $dates->getName());
            Assert::assertSame('job_class', $job->getName());

            return $schema->components([...$dates->getSchemaComponents(), ...$job->getSchemaComponents()]);
        },
        [
            'from' => 'QueueHealthTable.from',
            'until' => 'QueueHealthTable.until',
            'name' => 'QueueHealthTable.name',
        ],
    ],
]);

/**
 * @param  array<array-key, mixed>  $components
 * @return list<Field>
 */
function flattenDiagnosticsHelperFields(array $components): array
{
    $fields = [];

    foreach ($components as $component) {
        if (! $component instanceof Component) {
            continue;
        }

        if ($component instanceof Field) {
            $fields[] = $component;
        }

        array_push($fields, ...flattenDiagnosticsHelperFields(ReadsRawSchemaComponents::childComponents($component)));
    }

    return $fields;
}
