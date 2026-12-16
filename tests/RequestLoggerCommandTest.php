<?php

namespace AlwaysOpen\RequestLogger\Tests;

use AlwaysOpen\ProcessStamps\ProcessStampsServiceProvider;
use AlwaysOpen\RequestLogger\Console\Commands\MakeRequestLogTable;
use AlwaysOpen\RequestLogger\RequestLoggerServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

class RequestLoggerCommandTest extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        // Process-stamps 6.0.0 still uses the OrisIntel namespace.
        $processStampsProvider = class_exists(ProcessStampsServiceProvider::class)
            ? ProcessStampsServiceProvider::class
            : \OrisIntel\ProcessStamps\ProcessStampsServiceProvider::class;

        return [
            $processStampsProvider,
            RequestLoggerServiceProvider::class,
        ];
    }

    public function test_generates_valid_migration_file_name(): void
    {
        $command = new MakeRequestLogTable();

        $this->assertMatchesRegularExpression(
            '/\d{4}_\d{2}_\d{2}_\d{6}_test_logger\.php/',
            $command->generateMigrationFilename('test_logger'),
        );
    }

    public function test_generate_precision_value_default_value(): void
    {
        $command = new MakeRequestLogTable();

        $this->assertEquals(3, $command->generatePrecisionValue([]));
    }

    public function test_generate_precision_value_override_value(): void
    {
        $command = new MakeRequestLogTable();

        $this->assertEquals(9, $command->generatePrecisionValue(['log_timestamp_precision' => 9]));
    }

    public function test_generate_migration_process_stamps(): void
    {
        $command = new MakeRequestLogTable();

        $this->assertEquals(
            '$table->processIds();',
            $command->generateMigrationProcessStamps(['enable_process_stamps' => true]),
        );

        $this->assertEquals(
            '',
            $command->generateMigrationProcessStamps(['enable_process_stamps' => false]),
        );
    }

    public function test_generate_request_log_table_name(): void
    {
        $command = new MakeRequestLogTable();

        $this->assertEquals(
            'test_logger_log',
            $command->generateRequestLogTableName('TestLogger', ['table_suffix' => '_log']),
        );
    }

    public function test_command_writes_v2_1_model_and_migration(): void
    {
        $directory = sys_get_temp_dir() . '/request-logger-' . bin2hex(random_bytes(8));
        $models = $directory . '/app/Models';
        $migrations = $directory . '/database/migrations';

        try {
            File::ensureDirectoryExists($models);
            File::ensureDirectoryExists($migrations);
            $this->app->useAppPath($directory . '/app');
            config([
                'request-logger.model_path' => $models,
                'request-logger.migration_path' => $migrations,
            ]);

            $this->artisan('request-logger:make-table', ['object-name' => 'facebook'])->assertExitCode(0);

            $model = $models . '/FacebookRequestLog.php';
            $this->assertFileExists($model);
            $this->assertSame(file_get_contents(__DIR__ . '/fixtures/FacebookRequestLog.stub'), file_get_contents($model));

            $files = glob($migrations . '/*');
            $this->assertCount(1, $files);
            $this->assertMatchesRegularExpression(
                '/^\d{4}_\d{2}_\d{2}_\d{6}_create_facebook_request_logs_table\.php$/',
                basename($files[0]),
            );
            $this->assertSame(
                file_get_contents(__DIR__ . '/fixtures/create_facebook_request_logs_table.stub'),
                file_get_contents($files[0]),
            );
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_process_ids_macro_adds_the_existing_columns(): void
    {
        Schema::create('process_stamped_logs', function (Blueprint $table): void {
            $table->id();
            $table->processIds();
        });

        $this->assertSame(
            ['id', 'process_created_id', 'process_updated_id'],
            Schema::getColumnListing('process_stamped_logs'),
        );
    }

    public function test_provider_publishes_request_logger_config(): void
    {
        $paths = ServiceProvider::pathsToPublish(RequestLoggerServiceProvider::class, 'config');

        $this->assertSame([config_path('request-logger.php')], array_values($paths));
        $this->assertSame(realpath(__DIR__ . '/../config/request-logger.php'), realpath(array_key_first($paths)));
    }
}
