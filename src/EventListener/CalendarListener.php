<?php

namespace App\EventListener;

use App\Repository\AppointmentRepository;
use CalendarBundle\Entity\Event;
use CalendarBundle\Event\CalendarEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener(event: 'calendar.set_events', method: 'onCalendarSetEvents')]
class CalendarListener
{
    private AppointmentRepository $appointmentRepository;

    public function __construct(AppointmentRepository $appointmentRepository)
    {
        $this->appointmentRepository = $appointmentRepository;
    }

    public function onCalendarSetEvents(CalendarEvent $calendarEvent): void
    {
        $start = $calendarEvent->getStart();
        $end = $calendarEvent->getEnd();
        $filters = $calendarEvent->getFilters();

        // Fetch appointments that fall into the given date range
        $appointments = $this->appointmentRepository->createQueryBuilder('a')
            ->where('a.appointmentDate BETWEEN :start and :end')
            ->setParameter('start', $start->format('Y-m-d'))
            ->setParameter('end', $end->format('Y-m-d'))
            ->getQuery()
            ->getResult();

        foreach ($appointments as $appointment) {
            $dateStr = $appointment->getAppointmentDate()->format('Y-m-d');
            $timeStr = $appointment->getAppointmentTime()->format('H:i:s');
            
            $startDateTime = new \DateTime($dateStr . ' ' . $timeStr);
            $endDateTime = (clone $startDateTime)->modify('+30 minutes'); // Assumed duration

            $patientName = $appointment->getPatient() ? $appointment->getPatient()->getFullName() : ($appointment->getPatientName() ?: 'Rendez-vous');
            $title = sprintf('%s - %s', $patientName, $appointment->getStatusLabel());

            $event = new Event($title, $startDateTime, $endDateTime);

            // Optional: visual settings based on status
            $options = [];
            switch ($appointment->getStatus()) {
                case \App\Entity\Appointment::STATUS_PENDING:
                    $options['backgroundColor'] = '#f59e0b'; // warning/yellow
                    $options['borderColor'] = '#f59e0b';
                    break;
                case \App\Entity\Appointment::STATUS_CONFIRMED:
                    $options['backgroundColor'] = '#10b981'; // success/green
                    $options['borderColor'] = '#10b981';
                    break;
                case \App\Entity\Appointment::STATUS_COMPLETED:
                    $options['backgroundColor'] = '#3b82f6'; // primary/blue
                    $options['borderColor'] = '#3b82f6';
                    break;
                case \App\Entity\Appointment::STATUS_CANCELLED:
                    $options['backgroundColor'] = '#ef4444'; // danger/red
                    $options['borderColor'] = '#ef4444';
                    break;
                default:
                    $options['backgroundColor'] = '#6b7280'; // secondary/gray
                    $options['borderColor'] = '#6b7280';
                    break;
            }

            // Optional: link event to details view if you have a route
            // $options['url'] = '/appointments/' . $appointment->getId();

            $event->addOption('status', $appointment->getStatusLabel());
            $event->addOption('doctor', $appointment->getDoctor() ? $appointment->getDoctor()->getFullName() : 'Non assigné');

            $event->setOptions(array_merge($event->getOptions(), $options));

            $calendarEvent->addEvent($event);
        }
    }
}
