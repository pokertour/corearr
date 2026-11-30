<?php

use App\Enums\StackAction;
use App\Services\MediaStack\StackActionService;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Invisible global component: lets the command palette run stack actions from any page.
 */
new class extends Component {
    #[On('run-stack-action')]
    public function runAction(string $action, StackActionService $runner): void
    {
        $stackAction = StackAction::tryFrom($action);

        if ($stackAction === null) {
            return;
        }

        $result = $runner->run($stackAction);

        $this->dispatch('notify', title: $result['message'], type: $result['success'] ? 'success' : 'error');
    }
};

?>

<div class="hidden"></div>
