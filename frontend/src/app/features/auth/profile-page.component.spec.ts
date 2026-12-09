import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { EmsUser } from '../../core/auth/auth.models';
import { AuthService } from '../../core/auth/auth.service';
import { ProfilePageComponent } from './profile-page.component';

function createAuthMock(emailVerified: boolean) {
  const user: EmsUser = {
    id: 42,
    name: 'Dawit Mekonnen',
    email: 'dawit@example.test',
    email_verified: emailVerified,
    must_change_password: false,
    roles: ['teacher'],
    schools: [{ id: 5, name: 'Menelik' }],
  };

  return {
    currentUser: signal<EmsUser | null>(user),
    updateProfile: vi.fn((payload: { name: string; email: string; current_password: string }) =>
      of({ ...user, name: payload.name, email: payload.email }),
    ),
    updatePassword: vi.fn(() => of({ message: 'Password changed successfully.' })),
    resendEmailVerification: vi.fn(() => of({ message: 'Sent.' })),
  };
}

describe('ProfilePageComponent', () => {
  afterEach(() => {
    TestBed.resetTestingModule();
    vi.restoreAllMocks();
  });

  it('omits email-verification notices and resend button while preserving profile and password updates', async () => {
    for (const emailVerified of [false, true]) {
      TestBed.resetTestingModule();
      const authMock = createAuthMock(emailVerified);

      await TestBed.configureTestingModule({
        imports: [ProfilePageComponent],
        providers: [
          provideRouter([]),
          { provide: AuthService, useValue: authMock },
        ],
      }).compileComponents();

      const fixture = TestBed.createComponent(ProfilePageComponent);
      const component = fixture.componentInstance;
      fixture.detectChanges();

      const text = fixture.nativeElement.textContent as string;
      expect(text).not.toContain('Email address not verified yet');
      expect(text).not.toContain('Email address verified');
      expect(text).not.toContain('Resend verification email');
      expect(authMock.resendEmailVerification).not.toHaveBeenCalled();

      // Profile info update continues to work
      component.profileForm.setValue({
        name: 'Dawit Updated',
        email: 'dawit.updated@example.test',
        current_password: 'CurrentPassword123!',
      });
      component.saveProfile();
      fixture.detectChanges();

      expect(authMock.updateProfile).toHaveBeenCalledWith({
        name: 'Dawit Updated',
        email: 'dawit.updated@example.test',
        current_password: 'CurrentPassword123!',
      });
      expect(fixture.nativeElement.textContent).toContain('Profile saved.');

      // Password change continues to work
      component.passwordForm.setValue({
        current_password: 'CurrentPassword123!',
        password: 'NewStrongPassword123!',
        password_confirmation: 'NewStrongPassword123!',
      });
      component.changePassword();
      fixture.detectChanges();

      expect(authMock.updatePassword).toHaveBeenCalledWith({
        current_password: 'CurrentPassword123!',
        password: 'NewStrongPassword123!',
        password_confirmation: 'NewStrongPassword123!',
      });
      expect(fixture.nativeElement.textContent).toContain('Password changed successfully.');
    }
  });
});
