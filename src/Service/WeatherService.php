<?php

namespace App\Service;

class WeatherService
{
    /**
     * Simulates weather conditions for a given date to adjust cancellation/no-show risk.
     * In a production environment, this can be integrated with OpenWeatherMap or WeatherAPI.
     * For developer testing and production speed, it provides a stable simulated result.
     */
    public function getWeatherForDate(\DateTimeInterface $date): string
    {
        $dayOfMonth = (int) $date->format('j');
        $month = (int) $date->format('n');

        // Deterministic simulation based on the date seed
        $seed = ($dayOfMonth + $month) % 10;

        if ($seed === 3 || $seed === 7) {
            return 'rainy';
        }
        if ($seed === 0) {
            return 'stormy';
        }

        return 'sunny';
    }
}
