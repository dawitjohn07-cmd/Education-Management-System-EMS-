import { HttpErrorResponse } from '@angular/common/http';
import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';

@Component({
  standalone: true,
  imports: [ReactiveFormsModule, RouterLink],
  template: `
    <main class="auth-split">
      <aside class="auth-side">
        <a class="auth-brand" routerLink="/home">
          <span class="brand-mark" aria-hidden="true"><img src="images/ems-logo.png" alt="" width="106" height="66" /></span>
          <span><strong>EMS</strong><small>Education Management System</small></span>
        </a>
        <div class="auth-side-copy">
          <h2>One last step before you start.</h2>
          <p>Your temporary password was emailed to you. Replace it with a private one.</p>
        </div>
        <span></span>
      </aside>
      <div class="auth-main">
        <section class="account-card">
          <p class="eyebrow">First sign-in</p><h1>Set your own password</h1>
          <p>Choose a private password of at least 12 characters. You must do this before using the EMS.</p>
          @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }
          <form [formGroup]="form" (ngSubmit)="submit()">
            <label for="initial-current">Temporary password</label><input id="initial-current" type="password" formControlName="current_password" autocomplete="current-password" required>
            <label for="initial-new">New password</label><input id="initial-new" type="password" formControlName="password" autocomplete="new-password" minlength="12" required>
            <label for="initial-confirm">Confirm new password</label><input id="initial-confirm" type="password" formControlName="password_confirmation" autocomplete="new-password" minlength="12" required>
            <button type="submit" [disabled]="form.invalid || saving()">{{ saving() ? 'Saving…' : 'Set password and continue' }}</button>
          </form>
        </section>
      </div>
    </main>
  `,
  styleUrl: './account-workflows.component.scss',
})
export class FirstLoginPasswordComponent {
  private readonly builder = inject(FormBuilder).nonNullable;
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);
  readonly saving = signal(false);
  readonly error = signal<string | null>(null);
  readonly form = this.builder.group({
    current_password: ['', Validators.required],
    password: ['', [Validators.required, Validators.minLength(12)]],
    password_confirmation: ['', [Validators.required, Validators.minLength(12)]],
  });

  submit(): void {
    if (this.form.invalid || this.saving()) {
      this.form.markAllAsTouched();
      return;
    }

    this.saving.set(true);
    this.error.set(null);
    this.auth.updatePassword(this.form.getRawValue()).subscribe({
      next: () => {
        this.saving.set(false);
        void this.router.navigateByUrl('/workspace');
      },
      error: (error: unknown) => {
        this.saving.set(false);
        if (error instanceof HttpErrorResponse) {
          const errors = error.error?.errors as Record<string, string[]> | undefined;
          this.error.set(errors ? Object.values(errors).flat().join(' ') : error.error?.message ?? 'Password could not be changed.');
        } else {
          this.error.set('Password could not be changed. Please try again.');
        }
      },
    });
  }
}
