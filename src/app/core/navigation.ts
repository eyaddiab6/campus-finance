import { UserRole } from './models/campus.models';
export interface ModuleLink {
  label: string;
  description: string;
  url: string;
  roles: UserRole[];
}
export const moduleLinks: ModuleLink[] = [
  {
    label: 'Student Fees',
    description: 'Tuition invoices and payment records',
    url: '/student-fees',
    roles: ['student', 'accounting', 'admin'],
  },
  {
    label: 'Digital Wallet',
    description: 'Balance and spending',
    url: '/wallet',
    roles: ['student'],
  },
  {
    label: 'Food Ordering',
    description: 'Browse the campus food menu',
    url: '/food-ordering',
    roles: ['student'],
  },
  {
    label: 'Meal Plans',
    description: 'Cafeteria subscriptions',
    url: '/meal-plans',
    roles: ['student'],
  },
  {
    label: 'Payroll',
    description: 'Manage employee salary records',
    url: '/payroll',
    roles: ['admin', 'accounting'],
  },
  {
    label: 'Department Budget',
    description: 'Review income and expenditure',
    url: '/department-budget',
    roles: ['admin', 'accounting'],
  },
  {
    label: 'Cafeteria Orders',
    description: 'Track cafeteria order fulfilment',
    url: '/cafeteria-orders',
    roles: ['admin', 'cafeteria-staff'],
  },
];
