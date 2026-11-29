import { createRouter, createWebHistory } from 'vue-router';
import api from '@/api/axios';
import LoginView from '@/views/LoginView.vue';
import DashboardView from '@/views/DashboardView.vue';
import AnalysisView from '@/views/AnalysisView.vue';

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/login',
      name: 'login',
      component: LoginView,
      meta: { guestOnly: true },
    },
    {
      path: '/',
      name: 'dashboard',
      component: DashboardView,
      meta: { requiresAuth: true },
    },
    {
      path: '/board',
      name: 'board',
      component: () => import('@/views/BoardView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/analyses/latest',
      name: 'latest-analysis',
      meta: { requiresAuth: true },
      beforeEnter: async () => {
        try {
          const res = await api.get('/api/games');
          const games = res.data.data || [];
          const gameWithAnalysis = games.find((g: any) => g.analyses?.length > 0);

          if (gameWithAnalysis) {
            return `/analyses/${gameWithAnalysis.analyses[0].id}`;
          }
        } catch {
          // Bỏ qua lỗi và quay về dashboard
        }
        return '/';
      },
      component: AnalysisView,
    },
    {
      path: '/analyses/:id',
      name: 'analysis',
      component: AnalysisView,
      meta: { requiresAuth: true },
    },
  ],
});

let isAuthenticated: boolean | null = null;

router.beforeEach(async (to) => {
  if (isAuthenticated === null) {
    const token = localStorage.getItem('auth_token');
    if (!token) {
      isAuthenticated = false;
    } else {
      try {
        await api.get('/api/auth/me');
        isAuthenticated = true;
      } catch {
        localStorage.removeItem('auth_token');
        isAuthenticated = false;
      }
    }
  }

  if (to.meta.requiresAuth && !isAuthenticated) {
    return { name: 'login' };
  }

  if (to.meta.guestOnly && isAuthenticated) {
    return { name: 'dashboard' };
  }
});

// Export hàm để cập nhật nhanh trạng thái khi login/logout
export function setAuthState(status: boolean) {
  isAuthenticated = status;
  if (!status) {
    localStorage.removeItem('auth_token');
  }
}

export default router;