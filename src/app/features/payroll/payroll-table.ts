import { Component, Input, Output, EventEmitter } from '@angular/core';
import { CommonModule } from '@angular/common';
import { SalaryRecord } from '../../core/models/finance.models';

/** Presentation only; API calls and financial state remain in the parent. */
@Component({ selector: 'app-payroll-table', imports: [CommonModule], templateUrl: './payroll-table.html', styleUrl: './payroll-table.scss' })
export class PayrollTable {
  @Input() busy = false;
  @Input() records: SalaryRecord[] = [];
  @Output() paid = new EventEmitter<SalaryRecord>();
}
