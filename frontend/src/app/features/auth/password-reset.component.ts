import { HttpErrorResponse } from '@angular/common/http';
import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';

@Component({
  selector: 'app-password-reset',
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
          <h2>{{ mode === 'request' ? 'Locked out? We’ll get you back in.' : 'Choose a new password.' }}</h2>
          <p>{{ mode === 'request' ? 'Enter your account email and we’ll send a reset link if an account matches.' : 'Use the email and secure link from your reset message.' }}</p>
        </div>
        <span></span>
      </aside>
      <div class="auth-main">
        <section class="account-card">
          <a routerLink="/login">← Sign in</a>
          @if (mode === 'request') {
            <p class="eyebrow">Account recovery</p><h1>Reset your password</h1>
            <p>Enter your account email. If an account matches, we’ll send a reset link.</p>
            @if (notice()) { <p class="notice success" role="status">{{ notice() }}</p> }
            @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }
            <form [formGroup]="requestForm" (ngSubmit)="requestLink()">
              <label for="recovery-email">Email address</label><input id="recovery-email" type="email" formControlName="email" autocomplete="email" placeholder="name@school.edu.et" required>
              <button type="submit" [disabled]="requestForm.invalid || submitting()">{{ submitting() ? 'Sending…' : 'Send reset link' }}</button>
            </form>
          } @else {
            <p class="eyebrow">Account recovery</p><h1>Choose a new password</h1>
            <p>Use the email and secure link from your reset message.</p>
            @if (notice()) { <p class="notice success" role="status">{{ notice() }}</p> }
            @if (error()) { <p class="notice error" role="alert">{{ error() }}</p> }
            <form [formGroup]="resetForm" (ngSubmit)="reset()">
              <label for="reset-email">Email address</label><input id="reset-email" type="email" formControlName="email" autocomplete="email" required>
              <label for="reset-token">Reset token</label><input id="reset-token" formControlName="token" required>
              <label for="reset-password">New password</label><input id="reset-password" type="password" formControlName="password" autocomplete="new-password" minlength="12" required>
              <label for="reset-confirmation">Confirm new password</label><input id="reset-confirmation" type="password" formControlName="password_confirmation" autocomplete="new-password" minlength="12" required>
              <button type="submit" [disabled]="resetForm.invalid || submitting()">{{ submitting() ? 'Resetting…' : 'Set new password' }}</button>
            </form>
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
  readonly mode: 'request' | 'reset' = this.route.snapshot.routeConfig?.path === 'forgot-password' ? 'request' : 'reset';
  readonly submitting = signal(false);
  readonly notice = signal<string | null>(null);
  readonly error = signal<string | null>(null);
  readonly requestForm = this.formBuilder.group({
    email: ['', [Validators.required, Validators.email, Validators.maxLength(255)]],
  });
  readonly resetForm = this.formBuilder.group({
    email: ['', [Validators.required, Validators.email, Validators.maxLength(255)]],
    token: ['', Validators.required],
    password: ['', [Validators.required, Validators.minLength(12)]],
    password_confirmation: ['', [Validators.required, Validators.minLength(12)]],
  });

  constructor() {
    const parameters = this.route.snapshot.queryParamMap;
    this.resetForm.patchValue({ email: parameters.get('email') ?? '', token: parameters.get('token') ?? '' });
  }

  requestLink(): void {
    if (this.requestForm.invalid || this.submitting()) {
      this.requestForm.markAllAsTouched();
      return;
    }
    this.submit(() => this.auth.requestPasswordReset(this.requestForm.getRawValue()),
      'If an account uses that email address, a password reset link will be sent.');
  }

  reset(): void {
    if (this.resetForm.invalid || this.submitting()) {
      this.resetForm.markAllAsTouched();
      return;
    }
    this.submit(() => this.auth.resetPassword(this.resetForm.getRawValue()), 'Password reset successfully. You can now sign in.');
  }

  private submit(request: () => import('rxjs').Observable<{ message: string }>, successMessage: string): void {
    this.submitting.set(true);
    this.error.set(null);
    this.notice.set(null);
    request().subscribe({
      next: (response) => {
        this.notice.set(response.message || successMessage);
        this.submitting.set(false);
      },
      error: (error: unknown) => {
        this.error.set(this.message(error));
        this.submitting.set(false);
      },
    });
  }

  private message(error: unknown): string {
    if (!(error instanceof HttpErrorResponse)) {
      return 'The request could not be completed. Please try again.';
    }
    const errors = error.error?.errors as Record<string, string[]> | undefined;
    return errors ? Object.values(errors).flat().join(' ') : error.error?.message ?? 'The request could not be completed.';
  }
}
