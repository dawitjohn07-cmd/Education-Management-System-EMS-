import { HttpErrorResponse } from '@angular/common/http';
import { Component, inject, OnInit, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';

@Component({
  selector: 'app-profile-page',
  standalone: true,
  imports: [ReactiveFormsModule, RouterLink],
  template: `
    <main class="account-page">
      <header><a routerLink="/workspace">← Workspace</a><p class="eyebrow">Account settings</p><h1>Your profile</h1><p>Update your own account details and password. Your role and school access are managed separately.</p></header>
      @if (profileNotice()) { <p class="notice success" role="status">{{ profileNotice() }}</p> }
      @if (profileError()) { <p class="notice error" role="alert">{{ profileError() }}</p> }
      <div class="account-grid">
        <div class="account-stack">
          <section class="account-card">
            <h2>Profile information</h2>
            @if (auth.currentUser()?.email_verified) {
              <p class="notice success">Email address verified</p>
            } @else {
              <p class="notice">Email address not verified yet.</p>
              @if (verificationNotice()) { <p class="notice success" role="status">{{ verificationNotice() }}</p> }
              @if (verificationError()) { <p class="notice error" role="alert">{{ verificationError() }}</p> }
              <button type="button" (click)="resendVerification()" [disabled]="resendingVerification()">{{ resendingVerification() ? 'Sending…' : 'Resend verification email' }}</button>
            }
            <form [formGroup]="profileForm" (ngSubmit)="saveProfile()">
              <label for="profile-name">Name</label><input id="profile-name" formControlName="name" autocomplete="name" maxlength="255" required>
              <label for="profile-email">Email</label><input id="profile-email" type="email" formControlName="email" autocomplete="email" maxlength="255" required>
              <label for="profile-current-password">Current password to confirm changes</label><input id="profile-current-password" type="password" formControlName="current_password" autocomplete="current-password" required>
              <button type="submit" [disabled]="profileForm.invalid || savingProfile()">{{ savingProfile() ? 'Saving…' : 'Save profile' }}</button>
            </form>
          </section>
          <section class="account-card">
            <h2>Change password</h2><p>Use at least 12 characters and confirm the new password.</p>
            @if (passwordNotice()) { <p class="notice success" role="status">{{ passwordNotice() }}</p> }
            @if (passwordError()) { <p class="notice error" role="alert">{{ passwordError() }}</p> }
            <form [formGroup]="passwordForm" (ngSubmit)="changePassword()">
              <label for="current-password">Current password</label><input id="current-password" type="password" formControlName="current_password" autocomplete="current-password" required>
              <label for="new-password">New password</label><input id="new-password" type="password" formControlName="password" autocomplete="new-password" minlength="12" required>
              <label for="confirm-password">Confirm new password</label><input id="confirm-password" type="password" formControlName="password_confirmation" autocomplete="new-password" minlength="12" required>
              <button type="submit" [disabled]="passwordForm.invalid || savingPassword()">{{ savingPassword() ? 'Updating…' : 'Change password' }}</button>
            </form>
          </section>
        </div>

        @if (auth.currentUser(); as user) {
          <aside class="account-card">
            <h2>Your access</h2>
            <div class="access-person">
              <span class="access-avatar" aria-hidden="true">{{ user.name.trim().charAt(0).toUpperCase() }}</span>
              <div><strong>{{ user.name }}</strong><small>{{ user.email }}</small></div>
            </div>
            <div class="access-meta">
              <div class="access-row"><span>Roles</span><strong>{{ user.roles.join(', ').replaceAll('_', ' ') }}</strong></div>
              @if (user.schools?.length) {
                <div class="access-row"><span>School</span><strong>{{ user.schools?.[0]?.name }}</strong></div>
              }
            </div>
            <p class="notice">Role and scope can only be changed by an authorized administrator, and every change is audited.</p>
          </aside>
        }
      </div>
    </main>
  `,
  styleUrl: './account-workflows.component.scss',
})
export class ProfilePageComponent implements OnInit {
  private readonly formBuilder = inject(FormBuilder).nonNullable;
  readonly auth = inject(AuthService);

  readonly savingProfile = signal(false);
  readonly savingPassword = signal(false);
  readonly profileNotice = signal<string | null>(null);
  readonly profileError = signal<string | null>(null);
  readonly passwordNotice = signal<string | null>(null);
  readonly passwordError = signal<string | null>(null);
  readonly resendingVerification = signal(false);
  readonly verificationNotice = signal<string | null>(null);
  readonly verificationError = signal<string | null>(null);

  readonly profileForm = this.formBuilder.group({
    name: ['', [Validators.required, Validators.maxLength(255)]],
    email: ['', [Validators.required, Validators.email, Validators.maxLength(255)]],
    current_password: ['', Validators.required],
  });
  readonly passwordForm = this.formBuilder.group({
    current_password: ['', Validators.required],
    password: ['', [Validators.required, Validators.minLength(12)]],
    password_confirmation: ['', [Validators.required, Validators.minLength(12)]],
  });

  ngOnInit(): void {
    const user = this.auth.currentUser();
    if (user) {
      this.profileForm.patchValue({ name: user.name, email: user.email });
    }
  }

  saveProfile(): void {
    if (this.profileForm.invalid || this.savingProfile()) {
      this.profileForm.markAllAsTouched();
      return;
    }
    this.savingProfile.set(true);
    this.profileError.set(null);
    this.profileNotice.set(null);
    this.auth.updateProfile(this.profileForm.getRawValue()).subscribe({
      next: (user) => {
        this.profileForm.patchValue({ name: user.name, email: user.email, current_password: '' });
        this.profileNotice.set('Profile saved.');
        this.savingProfile.set(false);
      },
      error: (error: unknown) => {
        this.profileError.set(this.message(error));
        this.savingProfile.set(false);
      },
    });
  }

  changePassword(): void {
    if (this.passwordForm.invalid || this.savingPassword()) {
      this.passwordForm.markAllAsTouched();
      return;
    }
    this.savingPassword.set(true);
    this.passwordError.set(null);
    this.passwordNotice.set(null);
    this.auth.updatePassword(this.passwordForm.getRawValue()).subscribe({
      next: (response) => {
        this.passwordForm.reset();
        this.passwordNotice.set(response.message);
        this.savingPassword.set(false);
      },
      error: (error: unknown) => {
        this.passwordError.set(this.message(error));
        this.savingPassword.set(false);
      },
    });
  }

  resendVerification(): void {
    if (this.resendingVerification()) {
      return;
    }
    this.resendingVerification.set(true);
    this.verificationNotice.set(null);
    this.verificationError.set(null);
    this.auth.resendEmailVerification().subscribe({
      next: (response) => {
        this.verificationNotice.set(response.message);
        this.resendingVerification.set(false);
      },
      error: (error: unknown) => {
        this.verificationError.set(this.message(error));
        this.resendingVerification.set(false);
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
