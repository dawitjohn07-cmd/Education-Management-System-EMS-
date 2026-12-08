import { HttpErrorResponse } from '@angular/common/http';
import { Component, inject, signal } from '@angular/core';
import { AbstractControl, FormBuilder, ReactiveFormsModule, ValidationErrors, Validators } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';

function passwordsMatchValidator(control: AbstractControl): ValidationErrors | null {
  const password = control.get('password')?.value as string | undefined;
  const confirmation = control.get('password_confirmation')?.value as string | undefined;
  if (!password || !confirmation) {
    return null;
  }

  return password === confirmation ? null : { passwordMismatch: true };
}

@Component({
  selector: 'app-password-reset',
  standalone: true,
  imports: [ReactiveFormsModule, RouterLink],
  template: `
    <main class="auth-split">
      <aside class="auth-side">
        <a class="auth-brand" routerLink="/home">
          <span class="brand-mark" aria-hidden="true"><img src="images/ems-logo.svg" alt="" width="36" height="34" /></span>
          <span><strong>EMS</strong><small>Education Management System</small></span>
        </a>
        <div class="auth-side-copy">
          <h2>{{ step() === 'request' ? 'Locked out? We’ll send a reset code.' : 'Enter your verification code.' }}</h2>
          <p>{{ step() === 'request'
            ? 'Enter your account email and we’ll send a single-use 6-digit verification code if an account matches.'
            : 'Enter the 6-digit code from your email and choose a new password of at least 12 characters.' }}</p>
        </div>
        <span></span>
      </aside>
      <div class="auth-main">
        <section class="account-card">
          <a routerLink="/login">← Sign in</a>
          @if (step() === 'request') {
            <p class="eyebrow">Account recovery</p>
            <h1>Reset your password</h1>
            <p>Enter your account email. If an account matches, we’ll send a 6-digit verification code.</p>
            @if (notice()) { <p class="notice success" role="status">{{ notice() }}</p> }
            @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }
            <form [formGroup]="requestForm" (ngSubmit)="requestCode()" novalidate>
              <label for="recovery-email">Email address</label>
              <input
                id="recovery-email"
                type="email"
                formControlName="email"
                autocomplete="email"
                placeholder="name@school.edu.et"
                required
              />
              @if (requestForm.controls.email.touched && requestForm.controls.email.invalid) {
                <span class="field-error">Enter a valid email address.</span>
              }
              <button type="submit" [disabled]="requestForm.invalid || submitting()">
                {{ submitting() ? 'Sending code…' : 'Send reset code' }}
              </button>
            </form>
            <div class="form-secondary-actions">
              <button type="button" class="link-action" (click)="openResetStep()" [disabled]="submitting()">
                Already have a reset code? Enter it here
              </button>
            </div>
          } @else {
            <p class="eyebrow">Account recovery</p>
            <h1>Set a new password</h1>
            <p>Enter the 6-digit verification code sent to your email and choose a new password.</p>
            @if (notice()) { <p class="notice success" role="status">{{ notice() }}</p> }
            @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }
            @if (resetCompleted()) {
              <div class="form-secondary-actions">
                <a class="primary-link" routerLink="/login">Continue to sign in →</a>
              </div>
            } @else {
              <form [formGroup]="resetForm" (ngSubmit)="reset()" novalidate>
                <label for="reset-email">Email address</label>
                <input
                  id="reset-email"
                  type="email"
                  formControlName="email"
                  autocomplete="email"
                  placeholder="name@school.edu.et"
                  required
                />
                @if (resetForm.controls.email.touched && resetForm.controls.email.invalid) {
                  <span class="field-error">Enter a valid email address.</span>
                }

                <label for="reset-otp">Verification code (6 digits)</label>
                <input
                  id="reset-otp"
                  class="otp-input"
                  type="text"
                  inputmode="numeric"
                  autocomplete="one-time-code"
                  maxlength="6"
                  placeholder="000000"
                  formControlName="otp"
                  required
                />
                @if (resetForm.controls.otp.touched && resetForm.controls.otp.invalid) {
                  <span class="field-error">Enter the 6-digit numeric verification code from your email.</span>
                }

                <label for="reset-password">New password</label>
                <input
                  id="reset-password"
                  type="password"
                  formControlName="password"
                  autocomplete="new-password"
                  minlength="12"
                  placeholder="At least 12 characters"
                  required
                />
                @if (resetForm.controls.password.touched && resetForm.controls.password.invalid) {
                  <span class="field-error">Password must be at least 12 characters long.</span>
                }

                <label for="reset-confirmation">Confirm new password</label>
                <input
                  id="reset-confirmation"
                  type="password"
                  formControlName="password_confirmation"
                  autocomplete="new-password"
                  minlength="12"
                  placeholder="Re-enter your new password"
                  required
                />
                @if (resetForm.controls.password_confirmation.touched && resetForm.controls.password_confirmation.invalid) {
                  <span class="field-error">Confirm your new password (at least 12 characters).</span>
                } @else if (resetForm.controls.password_confirmation.touched && resetForm.hasError('passwordMismatch')) {
                  <span class="field-error">Password confirmation does not match.</span>
                }

                <button type="submit" [disabled]="resetForm.invalid || submitting() || resending()">
                  {{ submitting() ? 'Resetting password…' : 'Set new password' }}
                </button>
              </form>
              <div class="form-secondary-actions">
                <button
                  type="button"
                  class="secondary"
                  (click)="resendCode()"
                  [disabled]="resetForm.controls.email.invalid || submitting() || resending()"
                >
                  {{ resending() ? 'Resending code…' : 'Resend code' }}
                </button>
                <button type="button" class="link-action" (click)="openRequestStep()" [disabled]="submitting() || resending()">
                  Use a different email
                </button>
              </div>
            }
          }
        </section>
      </div>
    </main>
  `,
  styleUrl: './account-workflows.component.scss',
})
export class PasswordResetComponent {
  private readonly formBuilder = inject(FormBuilder).nonNullable;
  private readonly auth = inject(AuthService);
  private readonly route = inject(ActivatedRoute);

  readonly step = signal<'request' | 'reset'>(
    this.route.snapshot.routeConfig?.path === 'reset-password' ? 'reset' : 'request',
  );
  readonly submitting = signal(false);
  readonly resending = signal(false);
  readonly resetCompleted = signal(false);
  readonly notice = signal<string | null>(null);
  readonly error = signal<string | null>(null);

  readonly requestForm = this.formBuilder.group({
    email: ['', [Validators.required, Validators.email, Validators.maxLength(255)]],
  });

  readonly resetForm = this.formBuilder.group(
    {
      email: ['', [Validators.required, Validators.email, Validators.maxLength(255)]],
      otp: ['', [Validators.required, Validators.pattern(/^\d{6}$/)]],
      password: ['', [Validators.required, Validators.minLength(12)]],
      password_confirmation: ['', [Validators.required, Validators.minLength(12)]],
    },
    { validators: passwordsMatchValidator },
  );

  constructor() {
    const emailParam = this.route.snapshot.queryParamMap.get('email') ?? '';
    if (emailParam) {
      this.requestForm.patchValue({ email: emailParam });
      this.resetForm.patchValue({ email: emailParam });
    }
  }

  requestCode(): void {
    if (this.requestForm.invalid || this.submitting()) {
      this.requestForm.markAllAsTouched();
      return;
    }

    const email = this.requestForm.controls.email.value.trim();
    this.submitting.set(true);
    this.error.set(null);
    this.notice.set(null);
    this.resetCompleted.set(false);

    this.auth.requestPasswordReset({ email }).subscribe({
      next: (response) => {
        this.submitting.set(false);
        this.resetForm.patchValue({ email, otp: '', password: '', password_confirmation: '' });
        this.resetForm.markAsUntouched();
        this.step.set('reset');
        this.notice.set(
          response.message || 'If an account uses that email address, a password reset code has been sent.',
        );
      },
      error: (error: unknown) => {
        this.submitting.set(false);
        this.error.set(this.message(error));
      },
    });
  }

  resendCode(): void {
    if (this.resetForm.controls.email.invalid || this.submitting() || this.resending()) {
      this.resetForm.controls.email.markAsTouched();
      return;
    }

    const email = this.resetForm.controls.email.value.trim();
    this.resending.set(true);
    this.error.set(null);
    this.notice.set(null);

    this.auth.requestPasswordReset({ email }).subscribe({
      next: (response) => {
        this.resending.set(false);
        this.resetForm.controls.otp.setValue('');
        this.resetForm.controls.otp.markAsUntouched();
        this.notice.set(
          response.message || 'If an account uses that email address, a new password reset code has been sent.',
        );
      },
      error: (error: unknown) => {
        this.resending.set(false);
        this.error.set(this.message(error));
      },
    });
  }

  reset(): void {
    if (this.resetForm.invalid || this.submitting() || this.resending()) {
      this.resetForm.markAllAsTouched();
      return;
    }

    const raw = this.resetForm.getRawValue();
    this.submitting.set(true);
    this.error.set(null);
    this.notice.set(null);

    this.auth
      .resetPassword({
        email: raw.email.trim(),
        otp: raw.otp.trim(),
        password: raw.password,
        password_confirmation: raw.password_confirmation,
      })
      .subscribe({
        next: (response) => {
          this.submitting.set(false);
          this.resetCompleted.set(true);
          this.resetForm.patchValue({ otp: '', password: '', password_confirmation: '' });
          this.notice.set(
            response.message
              ? `${response.message} You can now sign in with your new password.`
              : 'Password reset successfully. You can now sign in with your new password.',
          );
        },
        error: (error: unknown) => {
          this.submitting.set(false);
          this.error.set(this.message(error));
        },
      });
  }

  openResetStep(): void {
    const email = this.requestForm.controls.email.value.trim();
    if (email) {
      this.resetForm.controls.email.setValue(email);
    }
    this.error.set(null);
    this.notice.set(null);
    this.resetCompleted.set(false);
    this.step.set('reset');
  }

  openRequestStep(): void {
    const email = this.resetForm.controls.email.value.trim();
    if (email) {
      this.requestForm.controls.email.setValue(email);
    }
    this.error.set(null);
    this.notice.set(null);
    this.resetCompleted.set(false);
    this.step.set('request');
  }

  private message(error: unknown): string {
    if (!(error instanceof HttpErrorResponse)) {
      return 'The request could not be completed. Please try again.';
    }
    if (error.status === 0) {
      return 'Unable to reach the EMS server. Please check your connection and try again.';
    }
    if (error.status === 429) {
      return error.error?.message || 'Too many attempts. Please wait a few minutes and try again.';
    }
    const errors = error.error?.errors as Record<string, string[]> | undefined;
    return errors ? Object.values(errors).flat().join(' ') : error.error?.message ?? 'The request could not be completed.';
  }
}
