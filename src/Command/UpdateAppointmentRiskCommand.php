<?php

namespace App\Command;

use App\Entity\Appointment;
use App\Repository\AppointmentRepository;
use App\Service\AppointmentPredictorService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:update-appointment-risk',
    description: 'Recalculates prediction risk scores and levels for all upcoming appointments.'
)]
class UpdateAppointmentRiskCommand extends Command
{
    public function __construct(
        private AppointmentRepository $appointmentRepository,
        private AppointmentPredictorService $predictorService,
        private EntityManagerInterface $entityManager
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('SmartCare: Recalculating Appointment Cancellation Risks');

        // Fetch all upcoming appointments (today onwards) that are not completed or cancelled
        $upcomingAppointments = $this->appointmentRepository->createQueryBuilder('a')
            ->where('a.appointmentDate >= :today')
            ->andWhere('a.status NOT IN (:excludedStatuses)')
            ->setParameter('today', new \DateTime('today'))
            ->setParameter('excludedStatuses', [Appointment::STATUS_COMPLETED, Appointment::STATUS_CANCELLED])
            ->getQuery()
            ->getResult();

        if (empty($upcomingAppointments)) {
            $io->warning('No upcoming active appointments found to recalculate.');
            return Command::SUCCESS;
        }

        $count = 0;
        foreach ($upcomingAppointments as $appointment) {
            $risk = $this->predictorService->predict($appointment);
            $appointment->setCancellationRiskScore($risk['score']);
            $appointment->setRiskLevel($risk['level']);
            $count++;
        }

        $this->entityManager->flush();

        $io->success(sprintf('Successfully updated risk scores and levels for %d upcoming appointments.', $count));

        return Command::SUCCESS;
    }
}
