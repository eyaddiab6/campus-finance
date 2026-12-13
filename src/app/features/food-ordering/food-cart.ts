import { Component, Input, Output, EventEmitter } from '@angular/core';
import { CommonModule } from '@angular/common';
import { CartLine } from '../../core/services/food-store.service';

/** Presentation only; API calls and financial state remain in the parent. */
@Component({ selector: 'app-food-cart', imports: [CommonModule], templateUrl: './food-cart.html', styleUrl: './food-cart.scss' })
export class FoodCart {
  @Input() busy = false;
  @Input() cart: CartLine[] = [];
  @Input() cartTotal = 0;
  @Input() checkoutInProgress = false;
  @Output() quantityChanged = new EventEmitter<{ id: string; quantity: number }>();
  @Output() removed = new EventEmitter<string>();
  @Output() checkoutRequested = new EventEmitter<void>();
}
