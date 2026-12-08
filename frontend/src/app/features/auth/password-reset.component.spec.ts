import { HttpErrorResponse } from '@angular/common/http';
import { TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';
import { of, Subject, throwError } from 'rxjs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { AuthService } from '../../core/auth/auth.service';
import { PasswordResetComponent } from './password-reset.component';

function routeFor(path: 'forgot-password' | 'reset-password', email?: string) {
  return {
    snapshot: {
      routeConfig: { path },
      queryParamMap: convertToParamMap(email ? { email } : {}),
    },
  };
}

describe('PasswordResetComponent (Email OTP flow)', () => {
  afterEach(() => {
    TestBed.resetTestingModule();
    vi.restoreAllMocks();
  });

  it('requests a reset OTP, shows loading state, transitions to code entry, and resets password', async () => {
    const requestSubject = new Subject<{ message: string }>();
    const resetSubject = new Subject<{ message: string }>();
    const authService = {
      requestPasswordReset: vi.fn(() => requestSubject.asObservable()),
      resetPassword: vi.fn(() => resetSubject.asObservable()),
    };

    await TestBed.configureTestingModule({
      imports: [PasswordResetComponent],
      providers: [
        provideRouter([]),
        { provide: AuthService, useValue: authService },
        { provide: ActivatedRoute, useValue: routeFor('forgot-password') },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(PasswordResetComponent);
    const component = fixture.componentInstance;
    fixture.detectChanges();

    expect(component.step()).toBe('request');

    component.requestForm.controls.email.setValue('teacher@school.edu.et');
    fixture.detectChanges();
    component.requestCode();
    fixture.detectChanges();

    expect(component.submitting()).toBe(true);
    expect(fixture.nativeElement.textContent).toContain('Sending code…');
    expect(authService.requestPasswordReset).toHaveBeenCalledWith({ email: 'teacher@school.edu.et' });

    requestSubject.next({
      message: 'If an account uses that email address, a password reset code has been sent.',
    });
    requestSubject.complete();
    fixture.detectChanges();

    expect(component.step()).toBe('reset');
    expect(component.resetForm.controls.email.value).toBe('teacher@school.edu.et');
    expect(fixture.nativeElement.querySelector('.notice.success')?.textContent).toContain(
      'If an account uses that email address, a password reset code has been sent.',
    );

    // Rejects invalid OTP format and mismatched confirmation before calling API
    component.resetForm.patchValue({
      otp: '123',
      password: 'NewSecurePassword2026!',
      password_confirmation: 'DifferentPassword2026!',
    });
    component.reset();
    fixture.detectChanges();
    expect(authService.resetPassword).not.toHaveBeenCalled();
    expect(fixture.nativeElement.textContent).toContain('Enter the 6-digit numeric verification code');
    expect(fixture.nativeElement.textContent).toContain('Password confirmation does not match.');

    // Valid 6-digit OTP & matching password calls API and clears sensitive fields on success
    component.resetForm.patchValue({
      otp: '482910',
      password: 'NewSecurePassword2026!',
      password_confirmation: 'NewSecurePassword2026!',
    });
    component.reset();
    fixture.detectChanges();

    expect(component.submitting()).toBe(true);
    expect(fixture.nativeElement.textContent).toContain('Resetting password…');
    expect(authService.resetPassword).toHaveBeenCalledWith({
      email: 'teacher@school.edu.et',
      otp: '482910',
      password: 'NewSecurePassword2026!',
      password_confirmation: 'NewSecurePassword2026!',
    });

    resetSubject.next({ message: 'Password reset successfully.' });
    resetSubject.complete();
    fixture.detectChanges();

    expect(component.resetCompleted()).toBe(true);
    expect(component.resetForm.controls.otp.value).toBe('');
    expect(component.resetForm.controls.password.value).toBe('');
    expect(fixture.nativeElement.querySelector('.notice.success')?.textContent).toContain('Password reset successfully.');
    expect(fixture.nativeElement.querySelector('a.primary-link')?.getAttribute('href')).toBe('/login');
  });

  it('displays server invalid/expired OTP errors, rate-limit errors, and supports resending codes', async () => {
    const authService = {
      requestPasswordReset: vi
        .fn()
        .mockReturnValueOnce(
          of({ message: 'If an account uses that email address, a password reset code has been sent.' }),
        )
        .mockReturnValueOnce(
          throwError(
            () =>
              new HttpErrorResponse({
                status: 429,
                error: { message: 'Too many password reset code requests. Please wait before requesting another code.' },
              }),
          ),
        ),
      resetPassword: vi.fn(() =>
        throwError(
          () =>
            new HttpErrorResponse({
              status: 422,
              error: {
                errors: {
                  otp: ['The verification code is invalid or has expired. Request a new code and try again.'],
                },
              },
            }),
        ),
      ),
    };

    await TestBed.configureTestingModule({
      imports: [PasswordResetComponent],
      providers: [
        provideRouter([]),
        { provide: AuthService, useValue: authService },
        { provide: ActivatedRoute, useValue: routeFor('reset-password', 'student@school.edu.et') },
      ],
    }).compileComponents();

    const fixture = TestBed.createComponent(PasswordResetComponent);
    const component = fixture.componentInstance;
    fixture.detectChanges();

    expect(component.step()).toBe('reset');
    expect(component.resetForm.controls.email.value).toBe('student@school.edu.et');

    // Invalid / expired OTP error displayed clearly
    component.resetForm.patchValue({
      otp: '999999',
      password: 'NewSecurePassword2026!',
      password_confirmation: 'NewSecurePassword2026!',
    });
    component.reset();
    fixture.detectChanges();

    expect(fixture.nativeElement.querySelector('.notice.error')?.textContent).toContain(
      'The verification code is invalid or has expired.',
    );

    // Resend succeeds and clears stale OTP input
    component.resendCode();
    fixture.detectChanges();
    expect(component.resetForm.controls.otp.value).toBe('');
    expect(fixture.nativeElement.querySelector('.notice.success')?.textContent).toContain(
      'a password reset code has been sent.',
    );

    // Rate-limited resend displays 429 error clearly
    component.resendCode();
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('.notice.error')?.textContent).toContain(
      'Too many password reset code requests.',
    );
  });
});
