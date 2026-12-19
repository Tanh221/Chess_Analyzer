<template>
  <div class="app-shell">
    <aside class="sidebar">
      <router-link to="/" class="brand brand-link">
        <div class="brand-icon">
          <img :src="chessIcon" alt="ChessAnalyzer" class="brand-logo" />
        </div>
        <span class="brand-name">Chess<span class="accent">Analyzer</span></span>
      </router-link>

      <nav class="nav-menu">
        <router-link to="/analyses/latest" class="nav-item" active-class="active">
          <img :src="analyzeIcon" alt="Analyze" class="nav-icon" />
          <span>Analyze</span>
        </router-link>

        <RouterLink to="/board" class="nav-item" active-class="active">
          <img :src="pawnIcon" alt="Analysis Board" class="nav-icon" />
          <span>Analysis Board</span>
        </RouterLink>

        <router-link to="/" class="nav-item" exact-active-class="active">
          <span>🕒</span>
          <span>Import / Game History</span>
        </router-link>
      </nav>

      <div class="sidebar-footer">
        <div class="user-info">
          <div class="avatar">{{ userInitials }}</div>
          <div class="user-meta">
            <div class="user-name">{{ user?.name || 'Player' }}</div>
            <div class="user-email">{{ user?.email || 'player@chess.local' }}</div>
          </div>
        </div>

        <button
          type="button"
          class="logout-btn"
          title="Đăng xuất"
          @click="handleLogout"
        >
          ↪
        </button>
      </div>
    </aside>

    <main class="main-content">
      <slot />
    </main>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import api from '@/api/axios';
import { setAuthState } from '@/router';

const router = useRouter();

const chessIcon = new URL('../assets/chess.png', import.meta.url).href;
const analyzeIcon = new URL('../assets/analyze.png', import.meta.url).href;
const pawnIcon = new URL('../assets/pawn.png', import.meta.url).href;

const handleLogout = async () => {
  try {
    await api.post('/api/auth/logout');
  } catch (e) {
    console.error('Lỗi logout:', e);
  } finally {
    setAuthState(false);
    router.push({ name: 'login' });
  }
};

const props = defineProps<{
  user?: { name: string; email: string } | null;
}>();

defineEmits(['logout']);

const userInitials = computed(() => {
  if (!props.user?.name) return 'CA';
  return props.user.name.slice(0, 2).toUpperCase();
});
</script>

<style scoped>
.app-shell {
  display: flex;
  min-height: 100vh;
}
.sidebar {
  width: 220px;
  flex-shrink: 0;
  background-color: var(--bg-surface);
  border-right: 1px solid var(--border-color);
  display: flex;
  flex-direction: column;
  padding: 16px 12px;
}
.brand {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 4px 8px 20px;
}
.brand-icon {
  width: 30px;
  height: 30px;
  background: var(--primary-teal);
  border-radius: 8px;
  display: grid;
  place-items: center;
  overflow: hidden;
  flex-shrink: 0;
}
.brand-logo {
  width: 20px !important;
  height: 20px !important;
  min-width: 20px !important;
  max-width: 20px !important;
  object-fit: contain;
  display: block;
}
.brand-name {
  font-weight: 700;
  font-size: 16px;
  letter-spacing: -0.3px;
}
.nav-menu {
  display: flex;
  flex-direction: column;
  gap: 6px;
  flex: 1;
}
.nav-item {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 12px;
  border-radius: 8px;
  color: var(--text-secondary);
  text-decoration: none;
  font-weight: 500;
  border: 1px solid transparent;
}
.nav-item:hover {
  background: var(--bg-surface-2);
  color: var(--text-primary);
}
.nav-item.active {
  background: var(--primary-teal);
  color: #fff;
}
.nav-icon {
  width: 18px !important;
  height: 18px !important;
  min-width: 18px !important;
  max-width: 18px !important;
  object-fit: contain;
  flex-shrink: 0;
  display: block;
}
.sidebar-footer {
  border-top: 1px solid var(--border-color);
  padding-top: 12px;
  display: flex;
  align-items: center;
  justify-content: space-between;
}
.user-info {
  display: flex;
  align-items: center;
  gap: 8px;
  overflow: hidden;
}
.avatar {
  width: 32px;
  height: 32px;
  border-radius: 50%;
  background: var(--bg-surface-2);
  border: 1px solid var(--border-color);
  display: grid;
  place-items: center;
  font-size: 12px;
  font-weight: 600;
  flex-shrink: 0;
}
.user-meta {
  overflow: hidden;
}
.user-name {
  font-size: 13px;
  font-weight: 600;
  white-space: nowrap;
  text-overflow: ellipsis;
  overflow: hidden;
}
.user-email {
  font-size: 11px;
  color: var(--text-muted);
  white-space: nowrap;
  text-overflow: ellipsis;
  overflow: hidden;
}
.logout-btn {
  background: transparent;
  border: 1px solid transparent;
  color: var(--text-secondary);
  width: 32px;
  height: 32px;
  border-radius: 8px;
  display: grid;
  place-items: center;
  font-size: 16px;
  cursor: pointer;
  transition: all 0.15s ease;
}
.logout-btn:hover {
  background: rgba(248, 51, 60, 0.15);
  border-color: rgba(248, 51, 60, 0.4);
  color: #ff8a90;
}
.main-content {
  flex: 1;
  padding: 20px 24px;
  overflow-x: hidden;
}
.brand-link {
  text-decoration: none;
  color: inherit;
  cursor: pointer;
  transition: opacity 0.15s ease;
}
.brand-link:hover {
  opacity: 0.85;
}
</style>