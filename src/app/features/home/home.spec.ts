import { TestBed } from '@angular/core/testing';
import { signal } from '@angular/core';
import { provideRouter } from '@angular/router';
import { Home } from './home';
import { Auth } from '../../core/services/auth';
describe('Home',()=>{let user:any;beforeEach(async()=>{user=signal(null);await TestBed.configureTestingModule({imports:[Home],providers:[provideRouter([]),{provide:Auth,useValue:{currentUser:user,logout:async()=>{}}}]}).compileComponents();});it('shows guest home content',()=>{const f=TestBed.createComponent(Home);f.detectChanges();expect(f.nativeElement.textContent).toContain('Campus Finance');f.destroy();});it('shows only links allowed for the authenticated role',()=>{user.set({id:'1',role:'student'});const f=TestBed.createComponent(Home);expect(f.componentInstance.availableLinks().some((l:any)=>l.url==='/wallet')).toBeTrue();expect(f.componentInstance.availableLinks().some((l:any)=>l.url==='/payroll')).toBeFalse();f.destroy();});});
