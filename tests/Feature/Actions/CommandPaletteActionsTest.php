<?php

declare(strict_types=1);

use Capell\Diagnostics\Actions\CommandPalette\DiscoverCommandPaletteCommandsAction;
use Capell\Diagnostics\Actions\CommandPalette\ExecuteCommandPaletteCommandAction;
use Capell\Diagnostics\Actions\CommandPalette\RedactCommandPaletteOutputAction;
use Capell\Diagnostics\Actions\CommandPalette\ValidateCommandPaletteParametersAction;
use Capell\Diagnostics\Data\CommandPaletteCommandData;
use Capell\Diagnostics\Data\CommandPaletteParameterData;
use Capell\Diagnostics\Enums\CommandPaletteDanger;
use Capell\Diagnostics\Enums\CommandPaletteParameterType;
use Capell\Diagnostics\Enums\CommandPaletteType;
use Capell\Diagnostics\Jobs\RunCommandPaletteArtisanJob;
use Capell\Diagnostics\Models\CommandPaletteRun;
use Capell\Diagnostics\Palette\CapellArtisanPaletteCommandProvider;
use Capell\Diagnostics\Tests\Fixtures\Autoload\TestCommandPaletteProvider;
use Capell\Diagnostics\Tests\Fixtures\SecretOutputCommandPaletteProvider;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Console\ClosureCommand;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Symfony\Component\Console\Command\Command;

it('discovers command palette commands from tagged providers in sort order', function (): void {
    app()->instance(TestCommandPaletteProvider::class, new TestCommandPaletteProvider);
    app()->tag([TestCommandPaletteProvider::class], 'capell.diagnostics.command-palette-provider');

    $commands = DiscoverCommandPaletteCommandsAction::run();
    $navigateIndex = array_search('test.navigate', array_keys($commands), true);
    $artisanIndex = array_search('test.artisan', array_keys($commands), true);

    throw_if(! is_int($navigateIndex) || ! is_int($artisanIndex), RuntimeException::class, 'Expected test command palette commands to be discovered.');

    expect(array_keys($commands))->toContain('test.navigate')
        ->and(array_keys($commands))->toContain('test.artisan')
        ->and($navigateIndex)
        ->toBeLessThan($artisanIndex);
});

it('validates command palette parameters using command parameter metadata', function (): void {
    $command = testPaletteArtisanCommand();

    $validated = ValidateCommandPaletteParametersAction::run($command, [
        'name' => 'Ben',
        '--loud' => true,
    ]);

    expect($validated)->toBe([
        'name' => 'Ben',
        '--loud' => true,
    ]);

    ValidateCommandPaletteParametersAction::run($command, [
        '--loud' => true,
    ]);
})->throws(ValidationException::class);

it('executes navigation commands and records successful command palette runs', function (): void {
    app()->instance(TestCommandPaletteProvider::class, new TestCommandPaletteProvider);
    app()->tag([TestCommandPaletteProvider::class], 'capell.diagnostics.command-palette-provider');

    Permission::findOrCreate('Execute:CommandPalettePage');
    $user = $this->createUserWithPermission('Execute:CommandPalettePage');
    $this->actingAs($user);

    $result = ExecuteCommandPaletteCommandAction::run('test.navigate', [], $user);

    $run = CommandPaletteRun::query()->firstOrFail();

    expect($result->successful)->toBeTrue()
        ->and($result->url)->toBe('/admin/diagnostics/system-health')
        ->and($result->runId)->toBe($run->getKey())
        ->and($run->status)->toBe('succeeded')
        ->and($run->command_id)->toBe('test.navigate');
});

it('executes artisan commands with validated parameters and stores command output', function (): void {
    Permission::findOrCreate('Execute:CommandPalettePage');
    $user = $this->createUserWithPermission('Execute:CommandPalettePage');
    $this->actingAs($user);

    Artisan::command('capell:test-output {name} {--loud}', function (): int {
        $name = $this->argument('name');
        $message = 'Hello ' . (is_scalar($name) ? (string) $name : '');

        if ($this->option('loud') === true) {
            $message = strtoupper($message);
        }

        $this->line($message);

        return Command::SUCCESS;
    });
    app()->instance(TestCommandPaletteProvider::class, new TestCommandPaletteProvider);
    app()->tag([TestCommandPaletteProvider::class], 'capell.diagnostics.command-palette-provider');

    $result = ExecuteCommandPaletteCommandAction::run('test.artisan', [
        'name' => 'Ben',
        '--loud' => true,
    ], $user);

    $run = CommandPaletteRun::query()->latest('id')->firstOrFail();

    expect($result->successful)->toBeTrue()
        ->and($result->title)->toBe('Test output completed')
        ->and($result->body)->toContain('HELLO BEN')
        ->and($run->output)->toContain('HELLO BEN')
        ->and($run->exit_code)->toBe(0);
});

it('redacts secrets before returning and storing command output', function (): void {
    Permission::findOrCreate('Execute:CommandPalettePage');
    $user = $this->createUserWithPermission('Execute:CommandPalettePage');
    $this->actingAs($user);

    Artisan::command('capell:test-secret-output', function (): int {
        $this->line('DB_PASSWORD=super-secret');
        $this->line('Authorization: Bearer sk_test_1234567890abcdef');
        $this->line('DATABASE_URL=mysql://user:secret-pass@example.test/db');
        $this->line('Public value stays visible.');

        return Command::SUCCESS;
    });

    app()->instance(SecretOutputCommandPaletteProvider::class, new SecretOutputCommandPaletteProvider);
    app()->tag([SecretOutputCommandPaletteProvider::class], 'capell.diagnostics.command-palette-provider');

    $result = ExecuteCommandPaletteCommandAction::run('test.secret-output', [], $user);
    $run = CommandPaletteRun::query()->latest('id')->firstOrFail();

    expect($result->body)->toContain('DB_PASSWORD=[redacted]')
        ->and($result->body)->toContain('Bearer [redacted]')
        ->and($result->body)->toContain('mysql://user:[redacted]@example.test/db')
        ->and($result->body)->toContain('Public value stays visible.')
        ->and($result->body)->not->toContain('super-secret')
        ->and($result->body)->not->toContain('secret-pass')
        ->and($run->output)->toBe($result->body);
});

it('queues background artisan commands and records their eventual output', function (): void {
    Queue::fake();
    $testCase = $this;
    Artisan::command('capell:test-background', function (): int {
        $this->line('Background work complete.');

        return Command::SUCCESS;
    });
    app()->instance(TestCommandPaletteProvider::class, new TestCommandPaletteProvider);
    app()->tag([TestCommandPaletteProvider::class], 'capell.diagnostics.command-palette-provider');

    Permission::findOrCreate('Execute:CommandPalettePage');
    $user = $testCase->createUserWithPermission('Execute:CommandPalettePage');
    $testCase->actingAs($user);

    $result = ExecuteCommandPaletteCommandAction::run('test.background', [], $user);
    $run = CommandPaletteRun::query()->latest('id')->firstOrFail();

    expect($result->successful)->toBeTrue()
        ->and($result->title)->toBe('Background command queued for background execution.')
        ->and($run->status)->toBe('queued');

    Queue::assertPushed(
        RunCommandPaletteArtisanJob::class,
        fn (RunCommandPaletteArtisanJob $job): bool => $job->runId === $run->getKey()
            && $job->command === 'capell:test-background',
    );

    (new RunCommandPaletteArtisanJob(
        runId: commandPaletteRunKey($run),
        command: 'capell:test-background',
    ))->handle();

    $run->refresh();

    expect($run->status)->toBe('succeeded')
        ->and($run->exit_code)->toBe(0)
        ->and($run->output)->toContain('Background work complete.');
});

it('keeps queued command parameters out of serialized job and plaintext storage', function (): void {
    $run = CommandPaletteRun::query()->create([
        'command_id' => 'test.background',
        'command_label' => 'Background command',
        'status' => 'queued',
        'parameters' => ['--token' => 'command-secret'],
        'started_at' => now(),
    ]);
    $job = new RunCommandPaletteArtisanJob(
        runId: commandPaletteRunKey($run),
        command: 'capell:test-background',
    );
    $rawParameters = DB::table('command_palette_runs')->where('id', $run->getKey())->value('parameters');

    expect($job)->toBeInstanceOf(ShouldBeEncrypted::class)
        ->and(serialize($job))->not->toContain('command-secret')
        ->and(is_string($rawParameters) ? $rawParameters : '')->not->toContain('command-secret')
        ->and($run->refresh()->parameters)->toBe(['--token' => 'command-secret']);
});

function commandPaletteRunKey(CommandPaletteRun $run): int
{
    $key = $run->getKey();

    if (! is_int($key)) {
        throw new LogicException('Expected an integer command palette run key.');
    }

    return $key;
}

it('redacts common secret output formats directly', function (): void {
    $output = RedactCommandPaletteOutputAction::run(implode(PHP_EOL, [
        'api_key: abc123secret',
        "'client_secret' => hunter2",
        'Nothing sensitive',
    ]));

    expect($output)->toContain('api_key: [redacted]')
        ->and($output)->toContain("'client_secret' => [redacted]")
        ->and($output)->toContain('Nothing sensitive')
        ->and($output)->not->toContain('hunter2');
});

it('hides passwords, tokens and keys wherever they stand', function (string $text, string $secret): void {
    expect(RedactCommandPaletteOutputAction::run('Before. ' . $text . "\nAfter."))
        ->not->toContain($secret)
        ->toContain('[redacted]')
        ->toContain('After.');
})->with([
    'in a sentence' => ['Login failed with password=hunter2, trying again.', 'hunter2'],
    'after a name with a space' => ['Your API key: abc123', 'abc123'],
    'after a secret key' => ['Secret key: abc123', 'abc123'],
    'in JSON' => ['{"api-key":"abc\"def","page":1}', 'def'],
    'in a table' => ['│ API key │ abc def │', 'abc def'],
    'as an option' => ['mysql --user root --password hunter2', 'hunter2'],
    'in a basic header' => ['Authorization: Basic dXNlcjpwYXNz', 'dXNlcjpwYXNz'],
    'in a lower case header' => ['authorization: bearer abcdef123456', 'abcdef123456'],
    'in an address with a user' => ['https://ben:p@ss/word@example.test/x', 'word'],
    'in an address without a user' => ['redis://:hunter2@localhost:6379', 'hunter2'],
    'alone in an address' => ['https://a1b2c3d4e5f6a7b8c9d0@git.example.test/x', 'a1b2c3d4e5f6a7b8c9d0'],
    'in the query of an address' => ['GET https://example.test/hook?page=2&access_token=abc123 failed', 'abc123'],
    'a payment key by its form' => ['Used ' . 'sk_' . 'live_' . str_repeat('a1', 12), str_repeat('a1', 12)],
    'a repository token by its form' => ['Used ' . 'ghp_' . str_repeat('b2', 18), str_repeat('b2', 18)],
    'an application key' => ['Set base64:' . str_repeat('Ab1', 14) . '=', str_repeat('Ab1', 14)],
    'a private key' => [sprintf("-----BEGIN %s-----\nMIIabc\n-----END %s-----", 'PRIVATE' . ' KEY', 'PRIVATE' . ' KEY'), 'MIIabc'],
]);

it('leaves words alone that only sound like a secret', function (string $text): void {
    expect(RedactCommandPaletteOutputAction::run($text))->toBe($text);
})->with([
    'TokenMismatchException: CSRF token mismatch.',
    "Access denied for user 'a'@'b' (using password: YES)",
    'http://localhost:8200/users/me@example.test',
    '│ Password policy │ Passed │',
    'Basic information about this site',
    'No API key is set.',
]);

it('keeps every letter of a command\'s output whole, and loses nothing to a broken byte', function (): void {
    expect(RedactCommandPaletteOutputAction::run("Åsa Öberg\nПривет, хорошо\n🎉\nBroken \xC3 byte"))
        ->toBe(implode(PHP_EOL, ['Åsa Öberg', 'Привет, хорошо', '🎉', "Broken \xC3 byte"]));
});

it('redacts a secret that straddles the output limit before truncating', function (): void {
    // The credential URL is cut mid-password by the limit: truncating first would leave a
    // fragment ("user:sec") that no pattern recognises.
    $output = str_repeat('a', 3983) . ' mysql://user:secret-pass@example.test/db';

    $redacted = RedactCommandPaletteOutputAction::run($output, RedactCommandPaletteOutputAction::OUTPUT_LIMIT);

    expect(mb_strlen($redacted))->toBe(RedactCommandPaletteOutputAction::OUTPUT_LIMIT)
        ->and($redacted)->not->toContain('user:sec')
        ->and($redacted)->toContain('mysql://user:[re');
});

it('does not leak a limit-straddling secret from foreground or background command output', function (): void {
    Permission::findOrCreate('Execute:CommandPalettePage');
    $user = $this->createUserWithPermission('Execute:CommandPalettePage');
    $this->actingAs($user);

    Artisan::command('capell:test-secret-output', function (): int {
        $this->getOutput()->write(str_repeat('a', 3983) . ' mysql://user:secret-pass@example.test/db');

        return Command::SUCCESS;
    });

    app()->instance(SecretOutputCommandPaletteProvider::class, new SecretOutputCommandPaletteProvider);
    app()->tag([SecretOutputCommandPaletteProvider::class], 'capell.diagnostics.command-palette-provider');

    $result = ExecuteCommandPaletteCommandAction::run('test.secret-output', [], $user);
    $run = CommandPaletteRun::query()->latest('id')->firstOrFail();

    expect($result->body)->not->toContain('user:sec')
        ->and($run->output)->not->toContain('user:sec')
        ->and(mb_strlen((string) $result->body))->toBeLessThanOrEqual(RedactCommandPaletteOutputAction::OUTPUT_LIMIT);

    $queued = CommandPaletteRun::query()->create([
        'command_id' => 'test.secret-output',
        'command_label' => 'Test secret output',
        'status' => 'queued',
        'parameters' => [],
        'started_at' => now(),
    ]);

    (new RunCommandPaletteArtisanJob(
        runId: commandPaletteRunKey($queued),
        command: 'capell:test-secret-output',
    ))->handle();

    expect($queued->refresh()->output)->not->toContain('user:sec')
        ->and($queued->output)->toContain('mysql://user:[re');
});

it('requires confirmation before executing commands marked for confirmation', function (): void {
    app()->instance(TestCommandPaletteProvider::class, new TestCommandPaletteProvider);
    app()->tag([TestCommandPaletteProvider::class], 'capell.diagnostics.command-palette-provider');

    Permission::findOrCreate('Execute:CommandPalettePage');
    $user = $this->createUserWithPermission('Execute:CommandPalettePage');
    $this->actingAs($user);

    ExecuteCommandPaletteCommandAction::run('test.confirmed', [], $user);
})->throws(AuthorizationException::class);

it('exposes only allow-listed capell artisan commands with allow-listed parameter metadata', function (): void {
    Artisan::command('capell:test-provider {name} {--force}', fn (): int => Command::SUCCESS)->describe('Run the test provider command.');
    Artisan::command(
        'capell:html-cache:diagnose {url?} {--site=} {--json}',
        fn (): int => Command::SUCCESS,
    );

    $commands = (new CapellArtisanPaletteCommandProvider)->commandPaletteCommands();
    $command = $commands['artisan.capell:html-cache:diagnose'];

    expect($commands)->not->toHaveKey('artisan.capell:test-provider')
        ->and($command->command)->toBe('capell:html-cache:diagnose')
        ->and(collect($command->parameters)->pluck('name')->all())->toBe(['url', '--site', '--json'])
        ->and($command->runInBackground)->toBeFalse();
});

it('rejects unmapped and guard-bypassing capell artisan commands', function (): void {
    Artisan::command('capell:test-untagged-destructive', fn (): int => Command::SUCCESS);
    Artisan::command('capell:demo {--allow-production}', fn (): int => Command::SUCCESS);

    $commands = (new CapellArtisanPaletteCommandProvider)->commandPaletteCommands();

    expect($commands)->not->toHaveKey('artisan.capell:test-untagged-destructive')
        ->and($commands)->not->toHaveKey('artisan.capell:demo');
});

it('uses explicit risk mapping for known capell artisan commands', function (string $artisanCommand, CommandPaletteDanger $expectedDanger, bool $expectedConfirmation): void {
    ensurePaletteArtisanCommandExists($artisanCommand);
    $commands = (new CapellArtisanPaletteCommandProvider)->commandPaletteCommands();
    $command = $commands['artisan.' . $artisanCommand];

    expect($command->danger)->toBe($expectedDanger)
        ->and($command->requiresConfirmation)->toBe($expectedConfirmation)
        ->and($command->runInBackground)->toBe($artisanCommand !== 'capell:html-cache:diagnose');
})->with([
    'queued diagnostics health' => ['capell:diagnostics:health', CommandPaletteDanger::Safe, false],
    'safe html cache diagnose' => ['capell:html-cache:diagnose', CommandPaletteDanger::Safe, false],
    'confirm html cache clear' => ['capell:html-cache:clear', CommandPaletteDanger::Confirm, true],
    'confirm stale cache processor' => ['capell:html-cache:process-stale', CommandPaletteDanger::Confirm, true],
]);

function testPaletteArtisanCommand(): CommandPaletteCommandData
{
    return new CommandPaletteCommandData(
        id: 'test.artisan',
        label: 'Test output',
        type: CommandPaletteType::Artisan,
        command: 'capell:test-output',
        parameters: [
            new CommandPaletteParameterData(
                name: 'name',
                label: 'Name',
                type: CommandPaletteParameterType::String,
                required: true,
            ),
            new CommandPaletteParameterData(
                name: '--loud',
                label: 'Loud',
                type: CommandPaletteParameterType::Boolean,
            ),
        ],
        sort: 20,
    );
}

function ensurePaletteArtisanCommandExists(string $artisanCommand): void
{
    if (array_key_exists($artisanCommand, Artisan::all())) {
        return;
    }

    Artisan::registerCommand(
        new ClosureCommand($artisanCommand, fn (): int => Command::SUCCESS),
    );
}

it('lets an operator with the command palette permission run an allow-listed artisan command', function (): void {
    ensurePaletteArtisanCommandExists('capell:html-cache:diagnose');
    Permission::findOrCreate('Execute:CommandPalettePage');
    $user = $this->createUserWithPermission('Execute:CommandPalettePage');
    $this->actingAs($user);

    $result = ExecuteCommandPaletteCommandAction::run('artisan.capell:html-cache:diagnose', [], $user);

    expect($result->successful)->toBeTrue();
});

it('refuses an allow-listed artisan command to a user without the command palette permission', function (): void {
    ensurePaletteArtisanCommandExists('capell:html-cache:diagnose');
    Permission::findOrCreate('View:CommandPalettePage');
    $user = $this->createUserWithPermission('View:CommandPalettePage');
    $this->actingAs($user);

    ExecuteCommandPaletteCommandAction::run('artisan.capell:html-cache:diagnose', [], $user);
})->throws(AuthorizationException::class);
