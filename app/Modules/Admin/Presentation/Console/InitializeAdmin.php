<?php
declare(strict_types=1);

namespace app\Modules\Admin\Presentation\Console;

use app\Modules\Admin\Application\AdminManagementService;
use app\Modules\Admin\Presentation\Http\AdminInput;
use think\console\Command;
use think\console\Input;
use think\console\Output;
use think\console\input\Argument;
use think\console\output\Ask;
use think\console\output\Question;

final class InitializeAdmin extends Command
{
    protected function configure(): void
    {
        $this->setName('admin:initialize')->setDescription('Initialize the first super administrator on an empty installation')
            ->addArgument('username', Argument::REQUIRED, 'Administrator username');
    }

    protected function execute(Input $input, Output $output): int
    {
        $username = (string) $input->getArgument('username');
        AdminInput::check(['username' => $username], ['username' => 'require|string|regex:/^[a-zA-Z0-9_-]{4,100}$/']);
        // No password argument/environment default: avoid shell history and process listings.
        $password = $this->secret($input, $output, 'Password (12-72 bytes): ');
        $confirmation = $this->secret($input, $output, 'Confirm password: ');
        if (!is_string($password) || !is_string($confirmation) || !hash_equals($password, $confirmation)) {
            $output->error('Password confirmation does not match');
            return 1;
        }
        $id = app(AdminManagementService::class)->bootstrap(strtolower($username), $password);
        $output->info('Initialized administrator ID ' . $id);
        return 0;
    }

    private function secret(Input $input, Output $output, string $prompt): mixed
    {
        $question = new Question($prompt);
        $question->setHidden(true);
        $question->setHiddenFallback(false);
        return (new Ask($input, $output, $question))->run();
    }
}
