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
  fallbackFocusSelector?: string;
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
          aria-describedby="ems-confirm-dialog-message"
          (keydown)="onDialogKeydown($event)">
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
                (ngModelChange)="onNoteChange()"
                [placeholder]="dialog.notePlaceholder || ''"
                [required]="!!dialog.noteRequired"></textarea>
            </label>
          }

          @if (validationError || error) {
            <div class="notice error" role="alert">{{ validationError || error }}</div>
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
  private lastTrigger: HTMLElement | null = null;

  @Input() set dialog(value: ConfirmDialogState | null) {
    const wasOpen = this.currentDialog !== null;
    const previousFallback = this.currentDialog?.fallbackFocusSelector ?? null;
    this.currentDialog = value;
    this.noteValue = '';
    this.validationError = null;

    if (!wasOpen && value !== null && typeof document !== 'undefined') {
      this.lastTrigger = document.activeElement instanceof HTMLElement ? document.activeElement : null;
      this.focusInitialControl();
    } else if (wasOpen && value === null) {
      this.restoreTriggerFocus(previousFallback);
    }
  }

  get dialog(): ConfirmDialogState | null {
    return this.currentDialog;
  }

  @Input() busy = false;
  @Input() error: string | null = null;
  @Output() readonly confirmed = new EventEmitter<string | null>();
  @Output() readonly cancelled = new EventEmitter<void>();
  @Output() readonly noteChanged = new EventEmitter<void>();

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

  onDialogKeydown(event: KeyboardEvent): void {
    if (event.key !== 'Tab') return;
    const dialogEl = event.currentTarget as HTMLElement | null;
    if (!dialogEl) return;
    const focusables = Array.from(
      dialogEl.querySelectorAll<HTMLElement>(
        'button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
      ),
    ).filter((el) => el.offsetParent !== null || el.getClientRects().length > 0);
    if (focusables.length === 0) return;
    const first = focusables[0];
    const last = focusables[focusables.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus({ preventScroll: true });
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus({ preventScroll: true });
    }
  }

  onNoteChange(): void {
    this.validationError = null;
    this.noteChanged.emit();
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

  private focusInitialControl(): void {
    setTimeout(() => {
      if (!this.currentDialog || typeof document === 'undefined') return;
      const target = document.querySelector<HTMLElement>(
        '.confirmation-dialog textarea[name="confirmDialogNote"], .confirmation-dialog .dialog-actions button:not([disabled])',
      );
      target?.focus({ preventScroll: true });
    }, 0);
  }

  private restoreTriggerFocus(fallbackSelector: string | null): void {
    const trigger = this.lastTrigger;
    this.lastTrigger = null;
    if (typeof document === 'undefined') return;
    setTimeout(() => {
      if (trigger?.isConnected) {
        trigger.focus({ preventScroll: true });
      } else if (fallbackSelector) {
        document.querySelector<HTMLElement>(fallbackSelector)?.focus({ preventScroll: true });
      }
    }, 0);
  }
}
