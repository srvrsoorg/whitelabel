<?php

namespace App\Console\Commands;

use App\Services\Setup\PanelSetup;
use App\Services\Setup\SetupFailed;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * Sets up a new panel, run once by the server when it installs one. Its values come as JSON on
 * stdin, so the password and the licence key are never on a command line.
 */
class PanelSetupCommand extends Command
{
    protected $signature = 'panel:setup';

    protected $description = 'Set up a new panel. Reads JSON on stdin: email, password, license_key, organization_id';

    public function handle(PanelSetup $setup): int
    {
        $input = json_decode($this->standardInput(), true);
        $validator = Validator::make(is_array($input) ? $input : [], [
            'email' => ['required', 'email', 'max:255'],
            // The login form's own limits.
            'password' => ['required', 'string', 'min:8', 'max:32'],
            'license_key' => ['required', 'string', 'max:255'],
            'organization_id' => ['required', 'integer', 'min:1'],
        ]);

        if ($validator->fails()) {
            // The rules' messages name the field, never its value.
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::INVALID;
        }

        try {
            $setup->run($validator->validated(), fn (string $line) => $this->info($line));
        } catch (SetupFailed $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (Throwable $e) {
            report($e);
            $this->error('The setup failed: '.class_basename($e).'. The panel\'s own log has the details.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** What arrived on stdin; tests replace it. */
    protected function standardInput(): string
    {
        return app()->bound('panel.setup.input') ? (string) app('panel.setup.input') : (string) stream_get_contents(STDIN);
    }
}
