import { HttpInterceptorFn } from '@angular/common/http';
import { environment } from '../../../environments/environment';

const apiBaseUrl = environment.apiUrl.replace(/\/api\/?$/, '');

export const apiCredentialsInterceptor: HttpInterceptorFn = (request, next) => {
  if (!request.url.startsWith(apiBaseUrl)) {
    return next(request);
  }

  const csrfToken = readCookie('XSRF-TOKEN');

  return next(request.clone({
    withCredentials: true,
    setHeaders: csrfToken ? { 'X-XSRF-TOKEN': csrfToken } : {},
  }));
};

function readCookie(name: string): string | null {
  if (typeof document === 'undefined') {
    return null;
  }

  const cookie = document.cookie
    .split('; ')
    .find((value) => value.startsWith(`${name}=`));

  return cookie ? decodeURIComponent(cookie.slice(name.length + 1)) : null;
}
