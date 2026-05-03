<?php

namespace App\Command;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;

#[AsCommand(
    name: 'app:test-mail',
    description: 'Send a test email through the configured Symfony Mailer transport.'
)]
class TestMailCommand extends Command
{
    public function __construct(
        private readonly MailerInterface $mailer,
        #[Autowire('%env(MAILER_FROM_EMAIL)%')]
        private readonly string $fromEmail,
        #[Autowire('%env(MAILER_DSN)%')]
        private readonly string $mailerDsn,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('to', InputArgument::REQUIRED, 'Recipient email address');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (
            str_contains($this->mailerDsn, 'CHANGE_ME_APP_PASSWORD')
            || str_contains($this->mailerDsn, 'GMAIL_APP_PASSWORD')
            || str_contains($this->mailerDsn, 'BREVO_SMTP_LOGIN')
            || str_contains($this->mailerDsn, 'MAILTRAP_USERNAME')
            || str_contains($this->mailerDsn, 'MAILTRAP_PASSWORD')
        ) {
            $output->writeln('<error>MAILER_DSN contient encore des valeurs placeholder.</error>');
            $output->writeln('<comment>Remplacez-les par un vrai mot de passe d application Google ou de vrais identifiants SMTP.</comment>');

            return Command::FAILURE;
        }

        $to = (string) $input->getArgument('to');

        $this->mailer->send(
            (new TemplatedEmail())
                ->from($this->fromEmail)
                ->to($to)
                ->subject('Test email MindSphere')
                ->html('<p>Si vous recevez cet email, la configuration Gmail SMTP fonctionne.</p>')
        );

        $output->writeln(sprintf('<info>Email de test envoyé à %s.</info>', $to));

        return Command::SUCCESS;
    }
}
