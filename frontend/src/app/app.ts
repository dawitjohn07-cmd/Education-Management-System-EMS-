import { Component, computed, effect, inject, signal } from '@angular/core';
import { NavigationEnd, Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { filter } from 'rxjs';
import { AuthService } from './core/auth/auth.service';
import { CommunicationApiService } from './features/communication/communication-api.service';

type NavTone = 'emerald' | 'blue' | 'violet' | 'amber' | 'rose' | 'teal';

interface AppMenuItem {
  title: string;
  path: string;
  group: string;
  hint: string;
  mark: string;
  icon: string;
  tone: NavTone;
  roles: readonly string[];
  badgeKey?: 'messages' | 'notifications';
}

interface AppMenuGroup {
  label: string;
  items: AppMenuItem[];
}

const appMenuItems: AppMenuItem[] = [
  { title: 'Accounts & Access', path: '/admin/accounts', group: 'Administration', hint: 'Staff roles and scope', mark: 'A', icon: 'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6l8-3zM9 12l2 2 4-4', tone: 'emerald', roles: ['system_admin'] },
  { title: 'Create Account', path: '/admin/accounts/create', group: 'Administration', hint: 'Add authorized staff account', mark: 'C', icon: 'M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2M9 11a4 4 0 100-8 4 4 0 000 8M19 8v6M16 11h6', tone: 'teal', roles: ['system_admin'] },
  { title: 'Audit Log', path: '/admin/audit-log', group: 'Administration', hint: 'Immutable account activity', mark: 'L', icon: 'M9 12h6M9 16h6M7 4h10a2 2 0 012 2v12a2 2 0 01-2 2H7a2 2 0 01-2-2V6a2 2 0 012-2z', tone: 'blue', roles: ['system_admin'] },
  { title: 'Regional reporting', path: '/regional-reporting', group: 'Reports', hint: 'Periods, mappings and summaries', mark: 'R', icon: 'M12 21a9 9 0 100-18 9 9 0 000 18zM3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18', tone: 'blue', roles: ['education_officer', 'director'] },
  { title: 'Assessments & results', path: '/assessments', group: 'Learning', hint: 'Assessment work and results', mark: 'G', icon: 'M9 4h6v3H9zM7 5H6a1 1 0 00-1 1v14a1 1 0 001 1h12a1 1 0 001-1V6a1 1 0 00-1-1h-1M9 12h6M9 16h4', tone: 'emerald', roles: ['teacher', 'director', 'record_officer', 'education_officer', 'student', 'parent'] },
  { title: 'Attendance', path: '/attendance', group: 'Learning', hint: 'Sessions, history and review', mark: 'T', icon: 'M5 12.5l4.5 4.5L19 7.5', tone: 'blue', roles: ['teacher', 'director', 'education_officer', 'student', 'parent'] },
  { title: 'Assignments', path: '/assignments', group: 'Learning', hint: 'Class work and submissions', mark: 'W', icon: 'M4 5a2 2 0 012-2h13v16H6a2 2 0 00-2 2V5zM4 19a2 2 0 012-2h13', tone: 'violet', roles: ['teacher', 'director', 'student', 'parent'] },
  { title: 'Timetable', path: '/timetable', group: 'School life', hint: 'Class schedules and periods', mark: 'S', icon: 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 7v5l3 2', tone: 'amber', roles: ['teacher', 'record_officer', 'director', 'education_officer', 'student', 'parent'] },
  { title: 'Exam schedules', path: '/exam-schedules', group: 'School life', hint: 'Upcoming exam sessions', mark: 'E', icon: 'M5 5h14a1 1 0 011 1v13a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1zM4 10h16M8 3v4M16 3v4', tone: 'rose', roles: ['teacher', 'record_officer', 'director', 'student', 'parent'] },
  { title: 'Students', path: '/students', group: 'Students', hint: 'Registration, enrollment, and roster', mark: 'S', icon: 'M16 20v-1a4 4 0 00-4-4H7a4 4 0 00-4 4v1M9.5 11a3.5 3.5 0 100-7 3.5 3.5 0 000 7M21 20v-1a4 4 0 00-3-3.9M16 4.2a3.5 3.5 0 010 6.6', tone: 'teal', roles: ['teacher', 'director', 'record_officer'] },
  { title: 'Parent accounts', path: '/parent-registration', group: 'Students', hint: 'Register and manage parents; link eligible students', mark: 'P', icon: 'M15 20v-1a4 4 0 00-4-4H6a4 4 0 00-4 4v1M8.5 11a3.5 3.5 0 100-7 3.5 3.5 0 000 7M19 8v6M16 11h6', tone: 'amber', roles: ['record_officer'] },
  { title: 'Teachers', path: '/teachers', group: 'Students', hint: 'Create and manage school teacher accounts', mark: 'T', icon: 'M3 9l9-5 9 5-9 5-9-5zM7 11.5V16c0 1.5 2.2 3 5 3s5-1.5 5-3v-4.5', tone: 'emerald', roles: ['record_officer'] },
  { title: 'Classes', path: '/classes', group: 'Students', hint: 'Classes, sections, and subject assignments', mark: 'C', icon: 'M12 3l9 5-9 5-9-5 9-5zM3 13l9 5 9-5', tone: 'blue', roles: ['record_officer', 'director'] },
  { title: 'Promotions & transfers', path: '/student-mobility', group: 'Students', hint: 'Student progression and mobility', mark: 'M', icon: 'M17 3l4 4-4 4M21 7H8a4 4 0 00-4 4M7 21l-4-4 4-4M3 17h13a4 4 0 004-4', tone: 'violet', roles: ['record_officer', 'director'] },
  { title: 'Documents & ID cards', path: '/student-records', group: 'Students', hint: 'Protected records and identification', mark: 'D', icon: 'M3 6h18v12H3zM3 10h18M7 15h4', tone: 'teal', roles: ['record_officer', 'director', 'student', 'parent'] },
  { title: 'Provisional rankings', path: '/rankings', group: 'Reports', hint: 'Staff-only results preview', mark: 'P', icon: 'M12 14a5 5 0 100-10 5 5 0 000 10zM8.5 13.5L7 21l5-3 5 3-1.5-7.5', tone: 'amber', roles: ['record_officer', 'director'] },
  { title: 'Messages', path: '/communication', group: 'Community', hint: 'Direct conversations', mark: 'M', icon: 'M4 5h16v11H9l-5 4V5z', tone: 'amber', badgeKey: 'messages', roles: ['teacher', 'record_officer', 'director', 'student', 'parent', 'education_officer'] },
  { title: 'Announcements', path: '/announcements', group: 'Community', hint: 'School notices and updates', mark: 'A', icon: 'M11 5L6 9H3v6h3l5 4V5zM15.5 8.5a5 5 0 010 7M18.5 6a8.5 8.5 0 010 12', tone: 'emerald', roles: ['teacher', 'record_officer', 'director', 'student', 'parent', 'education_officer'] },
  { title: 'Notifications', path: '/notifications', group: 'Community', hint: 'System alerts and updates', mark: 'N', icon: 'M18 8a6 6 0 10-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.73 21a2 2 0 01-3.46 0', tone: 'rose', badgeKey: 'notifications', roles: ['teacher', 'record_officer', 'director', 'student', 'parent', 'education_officer'] },
  { title: 'My profile', path: '/account/profile', group: 'Account', hint: 'Personal details and password', mark: 'U', icon: 'M20 21v-1a5 5 0 00-5-5H9a5 5 0 00-5 5v1M12 11a4 4 0 100-8 4 4 0 000 8', tone: 'violet', roles: ['system_admin', 'teacher', 'record_officer', 'director', 'student', 'parent', 'education_officer'] },
];

@Component({
  imports: [RouterLink, RouterLinkActive, RouterOutlet],
  selector: 'app-root',
  styleUrl: './app.scss',
  templateUrl: './app.html',
})
export class App {
  readonly homeIconPath = 'M3 11l9-8 9 8M5 10v10h14V10M10 20v-6h4v6';
  readonly schoolIconPath = 'M3 9l9-5 9 5-9 5-9-5zM7 11.5V16c0 1.5 2.2 3 5 3s5-1.5 5-3v-4.5';
  readonly logoutIconPath = 'M9 4H5a1 1 0 00-1 1v14a1 1 0 001 1h4M16 8l4 4-4 4M20 12H9';
  private readonly auth = inject(AuthService);
  private readonly communicationApi = inject(CommunicationApiService);
  private readonly router = inject(Router);
  private readonly currentPath = signal(this.router.url);
  readonly currentUser = this.auth.currentUser;
  readonly mobileNavigationOpen = signal(false);
  readonly unreadMessagesCount = this.communicationApi.unreadMessagesCount;
  readonly unreadNotificationsCount = this.communicationApi.unreadNotificationsCount;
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
    effect(() => {
      const user = this.currentUser();
      this.currentPath();
      if (!this.showNavigation() || !user || user.roles.includes('system_admin')) {
        this.communicationApi.resetUnreadCounts();
        return;
      }
      this.communicationApi.refreshUnreadCounts().subscribe({ error: () => {} });
    });
  }

  badgeCount(badgeKey?: 'messages' | 'notifications'): number {
    if (badgeKey === 'messages') return this.unreadMessagesCount();
    if (badgeKey === 'notifications') return this.unreadNotificationsCount();
    return 0;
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
