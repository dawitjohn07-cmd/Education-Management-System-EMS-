import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { map } from 'rxjs';
import { AuthService } from './auth.service';

export const roleGuard: CanActivateFn = (route) => {
  const authService = inject(AuthService);
  const router = inject(Router);
  const allowed = route.data['roles'] as string[] | undefined;

  return authService.loadCurrentUser().pipe(
    map((user) => user && (!allowed?.length || user.roles.some((role) => allowed.includes(role)))
      ? true
      : router.createUrlTree(['/workspace'])),
  );
};
