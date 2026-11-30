<?php

declare(strict_types=1);

use Pest\Mutate\Event\Events\TestSuite\FinishMutationSuite;
use Pest\Mutate\Event\Events\TestSuite\FinishMutationSuiteSubscriber;
use Pest\Mutate\Event\Facade;
use Pest\Mutate\Support\MutationTestResult;

require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/src/functions.php';

// Pest 4 counts timed-out mutants as tested in its standard score, but
// its final summary does not identify those mutants. Report them and a
// conservative score separately, without changing Pest's results.
if (getenv('PEST_MUTATION_TESTING') === false) {
    Facade::instance()->registerSubscriber(new class implements FinishMutationSuiteSubscriber {
        public function notify(FinishMutationSuite $event): void
        {
            $repository = $event->mutationSuite->repository;
            $total = $repository->total();
            $tested = $repository->tested();

            printf(
                "\nStrict mutation score: %.2f%% (%d/%d; timeouts: %d; pending: %d)\n",
                $total === 0 ? 0.0 : 100.0 * $tested / $total,
                $tested,
                $total,
                $repository->timedOut(),
                $repository->notRun(),
            );

            foreach ($repository->all() as $collection) {
                foreach ($collection->tests() as $test) {
                    if ($test->result() !== MutationTestResult::Timeout) {
                        continue;
                    }

                    $mutation = $test->mutation;
                    $path = str_replace(dirname(__DIR__) . DIRECTORY_SEPARATOR, '', $mutation->file->getPathname());
                    printf(
                        "Mutation timeout: %s:%d %s - ID: %s (%.2fs)\n",
                        $path,
                        $mutation->startLine,
                        $mutation->mutator::name(),
                        $test->getId(),
                        $test->duration(),
                    );
                }
            }
        }
    });
}
