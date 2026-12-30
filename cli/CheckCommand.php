<?php

namespace Grav\Plugin\Console;

use Grav\Common\Grav;
use Grav\Console\ConsoleCommand;
use Grav\Plugin\LaunchReadiness\Readiness;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

class CheckCommand extends ConsoleCommand
{
    protected function configure(): void
    {
        $this
            ->setName('check')
            ->setDescription('Is this site ready to launch?')
            ->addArgument('url', InputArgument::OPTIONAL, 'The live address, to look at the site from outside too')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Give the same as data')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Name every page, not only the first ten of each line')
            ->setHelp('Looks at settings, pages and links, and changes nothing. Ends with 0 when there is nothing to mend, else with 1.');
    }

    protected function serve(): int
    {
        require_once dirname(__DIR__) . '/classes/Readiness.php';

        $grav = Grav::instance();
        // Older versions of Admin end every request when no account is made yet, and with it this command
        $this->initializeGrav();
        $grav['config']->set('plugins.admin.route', '');
        $this->initializePages();
        $options = (array)$grav['config']->get('plugins.launch-readiness');

        $url = $this->input->getArgument('url');
        if ($url && !preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }
        $found = (new Readiness($grav, $options))->run($url);
        $mend = count(array_filter($found, static function ($one) {
            return $one['level'] === Readiness::MEND;
        }));

        if ($this->input->getOption('json')) {
            $this->output->writeln(json_encode($found, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), \Symfony\Component\Console\Output\OutputInterface::OUTPUT_RAW);

            return $mend ? 1 : 0;
        }

        $colour = [Readiness::MEND => 'red', Readiness::LOOK => 'yellow', Readiness::OK => 'green'];
        $most = $this->input->getOption('all') ? PHP_INT_MAX : 10;
        $this->output->writeln('');
        foreach ([Readiness::MEND, Readiness::LOOK, Readiness::OK] as $level) {
            foreach ($found as $one) {
                if ($one['level'] !== $level) {
                    continue;
                }
                $c = $colour[$level];
                $this->output->writeln(sprintf('  <%s>%s</%s>  %s: %s', $c, strtoupper(str_pad($level, 4)), $c, $one['check'], OutputFormatter::escape($one['found'])));
                foreach (array_slice($one['where'], 0, $most) as $place) {
                    $this->output->writeln('          ' . OutputFormatter::escape($place));
                }
                if (count($one['where']) > $most) {
                    $this->output->writeln(sprintf('          and %d more, see them with --all', count($one['where']) - $most));
                }
            }
        }
        $this->output->writeln('');
        $this->output->writeln($mend ? sprintf('  %d to mend before you launch.', $mend) : '  <green>Nothing to mend.</green>');
        $this->output->writeln('');

        return $mend ? 1 : 0;
    }
}
