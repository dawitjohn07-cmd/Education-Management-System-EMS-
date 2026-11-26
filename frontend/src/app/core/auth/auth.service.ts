import { HttpClient } from '@angular/common/http';
import { computed, inject, Injectable, signal } from '@angular/core';
import { Observable, catchError, map, of, switchMap, tap, throwError } from 'rxjs';
import { environment } from '../../../environments/environment';
import { ApiResponse, EmsUser, LoginCredentials, PasswordResetRequest, PasswordResetSubmission, PasswordUpdate, ProfileUpdate } from './auth.models';

@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly http = inject(HttpClient);
  private readonly apiUrl = environment.apiUrl;
  private readonly csrfCookieUrl = `${this.apiUrl.replace(/\/api\/?$/, '')}/sanctum/csrf-cookie`;

  readonly currentUser = signal<EmsUser | null>(null);
  readonly isAuthenticated = computed(() => this.currentUser() !== null);

  login(credentials: LoginCredentials): Observable<EmsUser> {
    return this.http.get<void>(this.csrfCookieUrl).pipe(
      switchMap(() => this.http.post<ApiResponse<EmsUser>>(`${this.apiUrl}/auth/login`, credentials)),
      map((response) => response.data),
      tap((user) => this.currentUser.set(user)),
    );
  }

  loadCurrentUser(): Observable<EmsUser | null> {
    if (this.currentUser()) {
      return of(this.currentUser());
    }

    return this.http.get<ApiResponse<EmsUser>>(`${this.apiUrl}/auth/me`).pipe(
      map((response) => response.data),
      tap((user) => this.currentUser.set(user)),
      catchError(() => {
        this.currentUser.set(null);
        return of(null);
      }),
    );
  }

  logout(): Observable<void> {
    return this.http.post<void>(`${this.apiUrl}/auth/logout`, {}).pipe(
      tap(() => this.currentUser.set(null)),
      catchError((error: unknown) => {
        this.currentUser.set(null);
        return throwError(() => error);
      }),
    );
  }

  updateProfile(profile: ProfileUpdate): Observable<EmsUser> {
    return this.http.put<ApiResponse<EmsUser>>(`${this.apiUrl}/auth/profile`, profile).pipe(
      map((response) => response.data),
      tap((user) => this.currentUser.set(user)),
    );
  }

  updatePassword(password: PasswordUpdate): Observable<{ message: string }> {
    return this.http.put<{ message: string }>(`${this.apiUrl}/auth/password`, password).pipe(
      tap(() => this.currentUser.update((user) => user ? { ...user, must_change_password: false } : null)),
    );
  }

  requestPasswordReset(request: PasswordResetRequest): Observable<{ message: string }> {
    return this.http.get<void>(this.csrfCookieUrl).pipe(
      switchMap(() => this.http.post<{ message: string }>(`${this.apiUrl}/auth/password/forgot`, request)),
    );
  }

  resetPassword(request: PasswordResetSubmission): Observable<{ message: string }> {
    return this.http.get<void>(this.csrfCookieUrl).pipe(
      switchMap(() => this.http.post<{ message: string }>(`${this.apiUrl}/auth/password/reset`, request)),
    );
  }

  resendEmailVerification(): Observable<{ message: string }> {
    return this.http.post<{ message: string }>(`${this.apiUrl}/auth/email/verification-notification`, {});
  }
}
