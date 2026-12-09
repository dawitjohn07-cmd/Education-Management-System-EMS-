import { HttpErrorResponse } from '@angular/common/http';
import { Component, ElementRef, OnDestroy, inject, signal, viewChild } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';

interface DustParticle {
  id: number;
  x: string;
  y: string;
  z: string;
  t: string;
  dl: string;
}

@Component({
  selector: 'app-login-page',
  imports: [ReactiveFormsModule, RouterLink],
  template: `
    <div class="login">
      <aside class="side">
        <span class="ring r1" aria-hidden="true"></span>
        <span class="ring r2" aria-hidden="true"></span>
        @for (p of particles; track p.id) {
          <s
            aria-hidden="true"
            [style.--x]="p.x"
            [style.--y]="p.y"
            [style.--z]="p.z"
            [style.--t]="p.t"
            [style.--dl]="p.dl"
          ></s>
        }
        <svg class="book" viewBox="0 0 64 60" aria-hidden="true">
          <path d="M5 7.6C5 5.4 7.3 4.1 9.2 5.2L30 17.5V55L7.5 42.3C6 41.4 5 39.8 5 38Z" />
          <path d="M34 17.5L54.8 5.2C56.7 4.1 59 5.4 59 7.6V15.2L45 23.4V30.8L59 22.6V31.2L45 39.4V46.8L59 38.6V39.2C59 40.9 58 42.5 56.5 43.3L34 55Z" />
        </svg>
        <a class="brand auth-brand" routerLink="/home" aria-label="EMS home">
          <span class="brand-mark" aria-hidden="true">
            <img src="images/ems-logo.svg" alt="" width="36" height="34" />
          </span>
          <span><strong>EMS</strong><small>Education Management System</small></span>
        </a>
        <div class="copy">
          <h2>Welcome back to your school workspace.</h2>
          <p>Sign in with the account your school or administrator gave you.</p>
        </div>
        <small class="foot">Role-based access · scoped to your school or region</small>
      </aside>

      <main class="main" id="login-main" tabindex="-1">
        <section class="card" [class.shake]="shaking()" aria-labelledby="login-title">
          <a class="back st" style="--i: 0" routerLink="/home"><span aria-hidden="true">←</span> EMS home</a>
          <p class="eyebrow st" style="--i: 1">Education Management System</p>
          <h1 id="login-title" class="st" style="--i: 2">Sign in</h1>
          <p class="intro2 st" style="--i: 3">Sign in with the account provided by your school.</p>

          @if (emailVerified) {
            <p class="note ok st" style="--i: 3" role="status">Your email address has been verified. You can sign in.</p>
          }

          <form [formGroup]="form" (ngSubmit)="submit()" novalidate>
            <div class="fld st" style="--i: 4">
              <label class="l" for="email">Email address</label>
              <input
                #emailInput
                id="email"
                type="email"
                autocomplete="username"
                formControlName="email"
                placeholder="name@school.edu.et"
                maxlength="255"
                required
                [attr.aria-invalid]="isEmailInvalid() ? 'true' : null"
                aria-describedby="email-err"
              />
              <span class="err" [class.show]="isEmailInvalid()" id="email-err">Enter a valid email address.</span>
            </div>

            <div class="fld st" style="--i: 5">
              <label class="l" for="password">Password</label>
              <div class="pw">
                <input
                  #passwordInput
                  id="password"
                  [type]="showPassword() ? 'text' : 'password'"
                  autocomplete="current-password"
                  formControlName="password"
                  placeholder="Your password"
                  required
                  [attr.aria-invalid]="isPasswordInvalid() ? 'true' : null"
                  aria-describedby="pw-err"
                />
                <button
                  class="eye"
                  type="button"
                  aria-controls="password"
                  [attr.aria-pressed]="showPassword()"
                  (click)="togglePassword()"
                >
                  {{ showPassword() ? 'Hide' : 'Show' }}
                </button>
              </div>
              <span class="err" [class.show]="isPasswordInvalid()" id="pw-err">Password is required.</span>
            </div>

            <div class="row st" style="--i: 6">
              <label class="rem">
                <input type="checkbox" formControlName="remember" />
                <span>Keep me signed in</span>
              </label>
              <a routerLink="/forgot-password">Forgot your password?</a>
            </div>

            @if (errorMessage()) {
              <p class="form-error" role="alert">{{ errorMessage() }}</p>
            }

            <button
              class="btn gold submit st"
              [class.ld]="isSubmitting()"
              style="--i: 7"
              type="submit"
              [disabled]="isSubmitting()"
              [attr.aria-busy]="isSubmitting() ? 'true' : null"
              (pointermove)="onButtonMove($event)"
              (pointerleave)="onButtonLeave($event)"
              (pointerdown)="onButtonRipple($event)"
            >
              Sign in
            </button>
          </form>
        </section>
      </main>
    </div>
  `,
  styleUrl: './login-page.component.scss',
})
export class LoginPageComponent implements OnDestroy {
  private readonly formBuilder = inject(FormBuilder).nonNullable;
  private readonly authService = inject(AuthService);
  private readonly router = inject(Router);
  private readonly emailInput = viewChild<ElementRef<HTMLInputElement>>('emailInput');
  private readonly passwordInput = viewChild<ElementRef<HTMLInputElement>>('passwordInput');

  readonly emailVerified = inject(ActivatedRoute).snapshot.queryParamMap.has('emailVerified');
  readonly isSubmitting = signal(false);
  readonly errorMessage = signal<string | null>(null);
  readonly showPassword = signal(false);
  readonly shaking = signal(false);

  readonly particles: readonly DustParticle[] = Array.from({ length: 16 }, (_, i) => ({
    id: i,
    x: `${(i * 6.3 + 3) % 98}%`,
    y: `${52 + ((i * 17) % 46)}%`,
    z: `${3 + ((i * 1.9) % 6)}px`,
    t: `${8 + ((i * 2.3) % 9)}s`,
    dl: `-${(i * 1.7) % 12}s`,
  }));

  readonly form = this.formBuilder.group({
    email: ['', [Validators.required, Validators.email, Validators.maxLength(255)]],
    password: ['', Validators.required],
    remember: false,
  });

  private shakeTimer: ReturnType<typeof setTimeout> | null = null;
  private readonly reducedMotion =
    typeof window !== 'undefined' &&
    typeof window.matchMedia === 'function' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  private readonly canHover =
    typeof window !== 'undefined' &&
    typeof window.matchMedia === 'function' &&
    window.matchMedia('(hover: hover)').matches;

  ngOnDestroy(): void {
    if (this.shakeTimer !== null) {
      clearTimeout(this.shakeTimer);
    }
  }

  isEmailInvalid(): boolean {
    return this.form.controls.email.touched && this.form.controls.email.invalid;
  }

  isPasswordInvalid(): boolean {
    return this.form.controls.password.touched && this.form.controls.password.invalid;
  }

  togglePassword(): void {
    this.showPassword.update((visible) => !visible);
  }

  onButtonMove(event: PointerEvent): void {
    if (this.reducedMotion || !this.canHover) {
      return;
    }
    const btn = event.currentTarget as HTMLElement | null;
    if (!btn) {
      return;
    }
    const r = btn.getBoundingClientRect();
    btn.style.setProperty('--bx', `${(event.clientX - r.left - r.width / 2) * 0.18}px`);
    btn.style.setProperty('--by', `${(event.clientY - r.top - r.height / 2) * 0.28}px`);
  }

  onButtonLeave(event: PointerEvent): void {
    const btn = event.currentTarget as HTMLElement | null;
    if (!btn) {
      return;
    }
    btn.style.setProperty('--bx', '0px');
    btn.style.setProperty('--by', '0px');
  }

  onButtonRipple(event: PointerEvent): void {
    if (this.reducedMotion) {
      return;
    }
    const btn = event.currentTarget as HTMLElement | null;
    if (!btn || (btn as HTMLButtonElement).disabled) {
      return;
    }
    const r = btn.getBoundingClientRect();
    const d = Math.max(r.width, r.height) * 2.2;
    const ripple = document.createElement('span');
    ripple.className = 'rp';
    ripple.style.cssText = `width:${d}px;height:${d}px;left:${event.clientX - r.left - d / 2}px;top:${event.clientY - r.top - d / 2}px`;
    btn.append(ripple);
    setTimeout(() => ripple.remove(), 700);
  }

  submit(): void {
    if (this.isSubmitting()) {
      return;
    }

    if (this.form.invalid) {
      this.form.markAllAsTouched();
      this.triggerShake();
      const target = this.form.controls.email.invalid
        ? this.emailInput()?.nativeElement
        : this.passwordInput()?.nativeElement;
      target?.focus();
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
        this.triggerShake();
      },
    });
  }

  private triggerShake(): void {
    if (this.reducedMotion) {
      return;
    }
    this.shaking.set(false);
    if (this.shakeTimer !== null) {
      clearTimeout(this.shakeTimer);
    }
    queueMicrotask(() => {
      this.shaking.set(true);
      this.shakeTimer = setTimeout(() => {
        this.shaking.set(false);
        this.shakeTimer = null;
      }, 480);
    });
  }
}
