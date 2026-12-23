<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Felix Kurth
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\EbookReader\Command;

use OCA\EbookReader\Service\SelfUpdateService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class SelfUpdate extends Command {
	public function __construct(
		private SelfUpdateService $selfUpdate,
	) {
		parent::__construct();
	}

	#[\Override]
	protected function configure(): void {
		$this->setName('ebookreader:self-update')
			->setDescription('Update E-Book Reader itself from the latest release of the fork repository')
			->addOption('check', 'c', InputOption::VALUE_NONE, 'Only check, do not update');
	}

	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$state = $this->selfUpdate->state(true);
		if ($state['error'] !== null) {
			$output->writeln('<error>' . $state['error'] . '</error>');
			return 1;
		}
		$output->writeln("installed {$state['installed']}, latest {$state['latest']}");
		if ($input->getOption('check') || !$state['available']) {
			$output->writeln($state['available'] ? 'update available' : 'up to date');
			return 0;
		}
		try {
			$result = $this->selfUpdate->update();
			$output->writeln("updated {$result['from']} -> {$result['to']}");
			return 0;
		} catch (\Throwable $e) {
			$output->writeln('<error>' . $e->getMessage() . '</error>');
			return 1;
		}
	}
}
