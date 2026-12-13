<?php

namespace Database\Seeders;

use App\Models\FoodItem;
use App\Models\MealPlan;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(DepartmentFinanceSeeder::class);
        foreach ([
            ['Demo Student', 'student@demo.test', 'student', 'Student123!', 'demo_student'],
            ['Demo Accounting', 'accounting@demo.test', 'accounting', 'Accounting123!', 'demo_accounting'],
            ['Demo Administrator', 'admin@demo.test', 'admin', 'Admin123!', 'demo_admin'],
            ['Demo Cafeteria Staff', 'staff@demo.test', 'cafeteria-staff', 'Staff123!', 'demo_staff'],
        ] as [$name,$email,$role,$password,$username]) {
            $user = User::query()->updateOrCreate(['email' => $email], ['name' => $name, 'username' => $username, 'role' => $role, 'password' => Hash::make($password)]);
            if ($role === 'student') {
                Wallet::query()->firstOrCreate(['user_id' => $user->id], ['balance' => '750.00']);
            }
        }
        foreach ([
            ['Chicken Sandwich', 'Sandwiches', 85], ['Beef Burger', 'Burgers', 120], ['Orange Juice', 'Drinks', 40],
        ] as [$name,$category,$price]) {
            FoodItem::query()->firstOrCreate(['name' => $name], ['category' => $category, 'price' => $price, 'available' => true]);
        }
        foreach ([
            ['PLAN001', 'Weekly Plan', 500, 7, 5], ['PLAN002', 'Monthly Plan', 1800, 30, 20],
        ] as [$id,$name,$price,$days,$meals]) {
            MealPlan::query()->updateOrCreate(['id' => $id], ['name' => $name, 'price' => $price, 'duration_days' => $days, 'meals_included' => $meals, 'available' => true]);
        }
    }
}
