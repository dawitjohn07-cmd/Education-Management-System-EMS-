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
      <aside class="auth-side">
        <a class="auth-brand" routerLink="/home" aria-label="EMS home">
          <span class="brand-mark" aria-hidden="true"><img src="images/ems-logo.png" alt="" width="106" height="66" /></span>
          <span><strong>EMS</strong><small>Education Management System</small></span>
        </a>
        <div class="auth-side-copy">
          <h2>Welcome back to your school workspace.</h2>
          <p>Sign in with the account your school or administrator gave you.</p>
        </div>
        <small class="auth-side-foot">Role-based access · scoped to your school or region</small>
      </aside>

      <div class="auth-main">
        <section class="login-card" aria-labelledby="login-title">
          <a class="back-home" routerLink="/home"><span aria-hidden="true">←</span> EMS home</a>
          <p class="eyebrow">Education Management System</p>
          <h1 id="login-title">Sign in</h1>
          <p class="intro">Sign in with the account provided by your school.</p>
          @if (emailVerified) { <p class="form-success" role="status">Your email address has been verified. You can sign in.</p> }

          <form [formGroup]="form" (ngSubmit)="submit()" novalidate>
            <label for="email">Email address</label>
            <input id="email" type="email" autocomplete="username" formControlName="email" placeholder="name@school.edu.et" />
            @if (form.controls.email.touched && form.controls.email.invalid) {
              <span class="field-error">Enter a valid email address.</span>
            }

            <label for="password">Password</label>
            <input id="password" type="password" autocomplete="current-password" formControlName="password" placeholder="Your password" />
            @if (form.controls.password.touched && form.controls.password.invalid) {
              <span class="field-error">Password is required.</span>
            }

            <div class="login-row">
              <label class="remember-option">
                <input type="checkbox" formControlName="remember" />
                <span>Keep me signed in</span>
              </label>
              <a class="recovery-link" routerLink="/forgot-password">Forgot your password?</a>
            </div>

            @if (errorMessage()) {
              <p class="form-error" role="alert">{{ errorMessage() }}</p>
            }

            <button type="submit" [disabled]="form.invalid || isSubmitting()">
              {{ isSubmitting() ? 'Signing in…' : 'Sign in' }}
            </button>
          </form>
        </section>
      </div>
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
