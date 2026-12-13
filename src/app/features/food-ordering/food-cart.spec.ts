import { TestBed } from '@angular/core/testing';
import { FoodCart } from './food-cart';

describe('FoodCart presentation', () => {
  it('renders the server total and emits the requested quantity without calculating money', () => {
    const fixture = TestBed.createComponent(FoodCart);
    fixture.componentRef.setInput('cart', [{ foodItem: { id: 'meal', name: 'Synthetic meal', price: 0.1 }, quantity: 3 }]);
    fixture.componentRef.setInput('cartTotal', 0.3);
    fixture.detectChanges();
    const changed = spyOn(fixture.componentInstance.quantityChanged, 'emit');
    const input = fixture.nativeElement.querySelector('input');
    input.value = '4'; input.dispatchEvent(new Event('change'));
    expect(changed).toHaveBeenCalledOnceWith({ id: 'meal', quantity: 4 });
    expect(fixture.nativeElement.querySelector('.cart-total').textContent).toContain('0.30');
    fixture.destroy();
  });
  it('disables checkout and cart edits while a request is in progress', () => {
    const fixture = TestBed.createComponent(FoodCart);
    fixture.componentRef.setInput('cart', [{ foodItem: { id: 'meal', name: 'Synthetic meal', price: 10 }, quantity: 1 }]);
    fixture.componentRef.setInput('busy', true);
    fixture.detectChanges();
    const checkout = spyOn(fixture.componentInstance.checkoutRequested, 'emit');
    fixture.nativeElement.querySelector('.checkout-button').click();
    expect(checkout).not.toHaveBeenCalled();
    expect(fixture.nativeElement.querySelector('input').disabled).toBeTrue();
    fixture.destroy();
  });
});
