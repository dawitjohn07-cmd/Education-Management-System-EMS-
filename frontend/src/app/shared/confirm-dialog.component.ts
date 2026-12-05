import { Component, EventEmitter, HostListener, Input, Output } from '@angular/core';
import { FormsModule } from '@angular/forms';

export interface ConfirmDialogState {
  eyebrow?: string;
  title: string;
  message: string;
  confirmLabel: string;
  cancelLabel?: string;
  tone?: 'primary' | 'danger';
  showNote?: boolean;
  noteLabel?: string;
  notePlaceholder?: string;
  noteRequired?: boolean;
}

@Component({
  selector: 'app-confirm-dialog',
  standalone: true,
  imports: [FormsModule],
  template: `
    @if (dialog) {
      <div class="dialog-backdrop" (click)="onBackdropClick($event)">
        <section
          class="confirmation-dialog"
          role="alertdialog"
          aria-modal="true"
          aria-labelledby="ems-confirm-dialog-title"
          aria-describedby="ems-confirm-dialog-message">
          @if (dialog.eyebrow) {
            <p class="eyebrow">{{ dialog.eyebrow }}</p>
          }
          <h2 id="ems-confirm-dialog-title">{{ dialog.title }}</h2>
          <p id="ems-confirm-dialog-message">{{ dialog.message }}</p>

          @if (dialog.showNote) {
            <label>
              {{ dialog.noteLabel || 'Review note' }}
              <textarea
                name="confirmDialogNote"
                rows="3"
                maxlength="2000"
                [(ngModel)]="noteValue"
                (ngModelChange)="validationError = null"
                [placeholder]="dialog.notePlaceholder || ''"
                [required]="!!dialog.noteRequired"></textarea>
            </label>
          }

          @if (validationError) {
            <div class="notice error" role="alert">{{ validationError }}</div>
          }

          <div class="dialog-actions">
            <button type="button" class="secondary" (click)="onCancel()" [disabled]="busy">
              {{ dialog.cancelLabel || 'Cancel' }}
            </button>
            <button
              type="button"
              [class.danger]="dialog.tone === 'danger'"
              (click)="onConfirm()"
              [disabled]="busy">
              {{ busy ? 'Working…' : dialog.confirmLabel }}
            </button>
          </div>
        </section>
      </div>
    }
  `,
})
export class ConfirmDialogComponent {
  private currentDialog: ConfirmDialogState | null = null;

  @Input() set dialog(value: ConfirmDialogState | null) {
    this.currentDialog = value;
    this.noteValue = '';
    this.validationError = null;
  }

  get dialog(): ConfirmDialogState | null {
    return this.currentDialog;
  }

  @Input() busy = false;
  @Output() readonly confirmed = new EventEmitter<string | null>();
  @Output() readonly cancelled = new EventEmitter<void>();

  noteValue = '';
  validationError: string | null = null;

  @HostListener('document:keydown.escape')
  handleEscape(): void {
    if (this.currentDialog && !this.busy) {
      this.onCancel();
    }
  }

  onBackdropClick(event: MouseEvent): void {
    if (event.target === event.currentTarget && !this.busy) {
      this.onCancel();
    }
  }

  onCancel(): void {
    this.validationError = null;
    this.cancelled.emit();
  }

  onConfirm(): void {
    if (!this.currentDialog) return;
    const trimmed = this.noteValue.trim();
    if (this.currentDialog.showNote && this.currentDialog.noteRequired && !trimmed) {
      this.validationError = 'Please enter a reason before continuing.';
      return;
    }
    this.validationError = null;
    this.confirmed.emit(this.currentDialog.showNote ? (trimmed || null) : null);
  }
}
