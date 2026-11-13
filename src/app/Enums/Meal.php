<?php

namespace App\Enums;

/**
 * The three meals of a travel day, in the order they are stored in BusinessTrip::$not_reimbursed_meals.
 */
enum Meal: int
{
    case BREAKFAST = 0;
    case LUNCH = 1;
    case DINNER = 2;
}
