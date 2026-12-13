import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { Api } from './api';
import { Auth } from './auth';
import { Payroll } from '../../features/payroll/payroll';
import { DepartmentBudget } from '../../features/department-budget/department-budget';

describe('Finance pages use the shared API', () => {
  let api: jasmine.SpyObj<Api>;
  beforeEach(() => {
    api = jasmine.createSpyObj<Api>('Api', ['get', 'post', 'put', 'delete']);
    api.get.and.resolveTo({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } });
    TestBed.configureTestingModule({
      providers: [
        { provide: Api, useValue: api },
        { provide: Auth, useValue: { currentUser: signal({ id: '2', role: 'accounting' }) } },
      ],
    });
  });

  it('loads payroll employees through Laravel rather than browser sample records', async () => {
    const fixture = TestBed.createComponent(Payroll);
    await fixture.whenStable();
    expect(api.get).toHaveBeenCalledWith('employees?page=1');
    expect(fixture.componentInstance.employees).toEqual([]);
    fixture.destroy();
  });

  it('loads departments through Laravel rather than creating sample financial records', async () => {
    const fixture = TestBed.createComponent(DepartmentBudget);
    await fixture.whenStable();
    expect(api.get).toHaveBeenCalledWith('departments?page=1');
    expect(fixture.componentInstance.records).toEqual([]);
    fixture.destroy();
  });
});
