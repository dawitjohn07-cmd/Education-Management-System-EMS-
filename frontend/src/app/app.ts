import { Component, computed, inject, signal } from '@angular/core';
import { NavigationEnd, Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { filter } from 'rxjs';
import { AuthService } from './core/auth/auth.service';

interface AppMenuItem {
  title: string;
  path: string;
  group: string;
  hint: string;
  mark: string;
  roles: readonly string[];
}

interface AppMenuGroup {
  label: string;
  items: AppMenuItem[];
}

const appMenuItems: AppMenuItem[] = [
  { title: 'Accounts & access', path: '/admin/accounts', group: 'Administration', hint: 'Staff roles and scope', mark: 'A', roles: ['system_admin'] },
  { title: 'Regional reporting', path: '/regional-reporting', group: 'Reports', hint: 'Periods, mappings and summaries', mark: 'R', roles: ['education_officer', 'director'] },
  { title: 'Assessments & results', path: '/assessments', group: 'Learning', hint: 'Assessment work and results', mark: 'G', roles: ['teacher', 'director', 'record_officer', 'education_officer', 'student', 'parent'] },
  { title: 'Attendance', path: '/attendance', group: 'Learning', hint: 'Sessions, history and review', mark: 'T', roles: ['teacher', 'record_officer', 'director', 'education_officer', 'student', 'parent'] },
  { title: 'Assignments', path: '/assignments', group: 'Learning', hint: 'Class work and submissions', mark: 'W', roles: ['teacher', 'record_officer', 'director', 'student', 'parent'] },
  { title: 'Timetable', path: '/timetable', group: 'School life', hint: 'Class schedules and periods', mark: 'S', roles: ['teacher', 'record_officer', 'director', 'education_officer', 'student', 'parent'] },
  { title: 'Exam schedules', path: '/exam-schedules', group: 'School life', hint: 'Upcoming exam sessions', mark: 'E', roles: ['teacher', 'record_officer', 'director', 'student', 'parent'] },
  { title: 'Students', path: '/students', group: 'Students', hint: 'Registration, enrollment, and roster', mark: 'S', roles: ['teacher', 'director', 'record_officer'] },
  { title: 'Parent accounts', path: '/parent-registration', group: 'Students', hint: 'Register and manage parents; link eligible students', mark: 'P', roles: ['record_officer'] },
  { title: 'Teachers', path: '/teachers', group: 'Students', hint: 'Create and manage school teacher accounts', mark: 'T', roles: ['record_officer'] },
  { title: 'Classes', path: '/classes', group: 'Students', hint: 'Classes, sections, and subject assignments', mark: 'C', roles: ['record_officer', 'director'] },
  { title: 'Promotions & transfers', path: '/student-mobility', group: 'Students', hint: 'Student progression and mobility', mark: 'M', roles: ['record_officer', 'director'] },
  { title: 'Documents & ID cards', path: '/student-records', group: 'Students', hint: 'Protected records and identification', mark: 'D', roles: ['record_officer', 'director', 'student', 'parent'] },
  { title: 'Provisional rankings', path: '/rankings', group: 'Reports', hint: 'Staff-only results preview', mark: 'P', roles: ['record_officer', 'director'] },
  { title: 'Messages & announcements', path: '/communication', group: 'Community', hint: 'School communication', mark: 'M', roles: ['teacher', 'record_officer', 'director', 'student', 'parent', 'education_officer'] },
  { title: 'My profile', path: '/account/profile', group: 'Account', hint: 'Personal details and password', mark: 'U', roles: ['system_admin', 'teacher', 'record_officer', 'director', 'student', 'parent', 'education_officer'] },
];

@Component({
  imports: [RouterLink, RouterLinkActive, RouterOutlet],
  selector: 'app-root',
  styleUrl: './app.scss',
  templateUrl: './app.html',
})
export class App {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);
  private readonly currentPath = signal(this.router.url);
  readonly currentUser = this.auth.currentUser;
  readonly mobileNavigationOpen = signal(false);
  readonly pageTitle = computed(() => {
    const path = this.currentPath().split('?')[0].replace(/\/$/, '') || '/';
    const item = [...appMenuItems].sort((left, right) => right.path.length - left.path.length)
      .find((candidate) => path === candidate.path || path.startsWith(`${candidate.path}/`));
    return path === '/workspace' || path === '/' ? 'Overview' : item?.title ?? 'Your workspace';
  });
  readonly showNavigation = computed(() => {
    const path = this.currentPath().split('?')[0];
    const user = this.currentUser();
    return user !== null && !user.must_change_password && !['/home', '/login', '/forgot-password', '/reset-password'].includes(path);
  });
  readonly menuGroups = computed<AppMenuGroup[]>(() => {
    const roles = this.currentUser()?.roles ?? [];
    const availableItems = appMenuItems.filter((item) => item.roles.some((role) => roles.includes(role)));
    const groupNames = [...new Set(availableItems.map((item) => item.group))];
    return groupNames.map((label) => ({ label, items: availableItems.filter((item) => item.group === label) }));
  });

  constructor() {
    this.router.events.pipe(filter((event) => event instanceof NavigationEnd)).subscribe((event) => {
      this.currentPath.set(event.urlAfterRedirects);
    });
  }

  initials(name: string): string {
    return name.trim().split(/\s+/).slice(0, 2).map((part) => part.charAt(0)).join('').toUpperCase();
  }

  toggleMobileNavigation(): void {
    this.mobileNavigationOpen.update((open) => !open);
  }

  roleLabel(role: string): string {
    return role.split('_').map((part) => part.charAt(0).toUpperCase() + part.slice(1)).join(' ');
  }

  signOut(): void {
    this.auth.logout().subscribe({
      next: () => void this.router.navigateByUrl('/login'),
      error: () => void this.router.navigateByUrl('/login'),
    });
  }
}
