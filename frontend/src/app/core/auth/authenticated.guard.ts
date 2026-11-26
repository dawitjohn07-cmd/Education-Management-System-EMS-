import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { catchError, map, of } from 'rxjs';
import { AuthService } from './auth.service';

export const authenticatedGuard: CanActivateFn = (route) => {
  const authService = inject(AuthService);
  const router = inject(Router);

  return authService.loadCurrentUser().pipe(
    map((user) => {
      if (!user) return router.createUrlTree(['/login']);
      if (user.must_change_password && route.routeConfig?.path !== 'account/first-login') {
        return router.createUrlTree(['/account/first-login']);
      }

      return true;
    }),
    catchError(() => of(router.createUrlTree(['/login']))),
  );
};
