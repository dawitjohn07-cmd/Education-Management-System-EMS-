import { HttpErrorResponse } from '@angular/common/http';
import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';

@Component({
  selector: 'app-login-page',
  imports: [ReactiveFormsModule, RouterLink],
  template: `
    <main class="login-layout">
      <section class="login-card" aria-labelledby="login-title">
        <a class="back-home" routerLink="/home"><span aria-hidden="true">←</span> EMS home</a>
        <a class="brand-mark" routerLink="/home" aria-label="Back to EMS home">E</a>
        <p class="eyebrow">Education Management System</p>
        <h1 id="login-title">Welcome back</h1>
        <p class="intro">Sign in with the account provided by your school.</p>
          @if (emailVerified) { <p class="form-success" role="status">Your email address has been verified. You can sign in.</p> }

        <form [formGroup]="form" (ngSubmit)="submit()" novalidate>
          <label for="email">Email address</label>
          <input id="email" type="email" autocomplete="username" formControlName="email" />
          @if (form.controls.email.touched && form.controls.email.invalid) {
            <span class="field-error">Enter a valid email address.</span>
          }

          <label for="password">Password</label>
          <input id="password" type="password" autocomplete="current-password" formControlName="password" />
          @if (form.controls.password.touched && form.controls.password.invalid) {
            <span class="field-error">Password is required.</span>
          }

          <a class="recovery-link" routerLink="/forgot-password">Forgot your password?</a>

          <label class="remember-option">
            <input type="checkbox" formControlName="remember" />
            <span>Keep me signed in</span>
          </label>

          @if (errorMessage()) {
            <p class="form-error" role="alert">{{ errorMessage() }}</p>
          }

          <button type="submit" [disabled]="form.invalid || isSubmitting()">
            {{ isSubmitting() ? 'Signing in…' : 'Sign in' }}
          </button>
        </form>
      </section>
    </main>
  `,
  styleUrl: './login-page.component.scss',
})
export class LoginPageComponent {
  private readonly formBuilder = inject(FormBuilder).nonNullable;
  private readonly authService = inject(AuthService);
  private readonly router = inject(Router);
  readonly emailVerified = inject(ActivatedRoute).snapshot.queryParamMap.has('emailVerified');

  readonly isSubmitting = signal(false);
  readonly errorMessage = signal<string | null>(null);
  readonly form = this.formBuilder.group({
    email: ['', [Validators.required, Validators.email, Validators.maxLength(255)]],
    password: ['', Validators.required],
    remember: false,
  });

  submit(): void {
    if (this.form.invalid || this.isSubmitting()) {
      this.form.markAllAsTouched();
      return;
    }

    this.isSubmitting.set(true);
    this.errorMessage.set(null);

    this.authService.login(this.form.getRawValue()).subscribe({
      next: (user) => {
        this.isSubmitting.set(false);
        void this.router.navigateByUrl(user.must_change_password ? '/account/first-login' : '/workspace');
      },
      error: (error: HttpErrorResponse) => {
        this.isSubmitting.set(false);
        const message = error.status === 422
          ? 'The email or password is incorrect, or the account is inactive.'
          : error.status === 0
            ? 'Unable to reach the sign-in service. Check that the EMS server is running.'
            : error.status === 429
              ? 'Too many sign-in attempts. Please wait a minute and try again.'
              : `Sign in failed (HTTP ${error.status}).`;
        this.errorMessage.set(message);
      },
    });
  }
}
