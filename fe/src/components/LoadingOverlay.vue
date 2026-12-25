<template>
  <transition name="fade-overlay">
    <div v-if="visible" class="loading-backdrop" :class="{ fullscreen }">
      <div class="loading-card">
        <div class="orbit-ring">
          <div class="orbit-core">
            <img :src="chessIcon" alt="ChessAnalyzer" class="orbit-logo" />
          </div>
        </div>

        <div class="loading-text-wrap">
          <span class="loading-title">{{ text }}</span>
          <span class="loading-dots" aria-hidden="true">
            <span></span><span></span><span></span>
          </span>
        </div>

        <p v-if="subtext" class="loading-sub">{{ subtext }}</p>
      </div>
    </div>
  </transition>
</template>

<script setup lang="ts">
withDefaults(
  defineProps<{
    visible: boolean;
    text?: string;
    subtext?: string;
    fullscreen?: boolean;
  }>(),
  {
    text: 'Loading dashboard',
    subtext: '',
    fullscreen: false,
  }
);

const chessIcon = new URL('../assets/chess.png', import.meta.url).href;
</script>

<style scoped>
.loading-backdrop {
  position: fixed;
  inset: 0;
  z-index: 9999;
  display: grid;
  place-items: center;
  background: rgba(13, 20, 19, 0.78);
  backdrop-filter: blur(6px);
}

.loading-backdrop.fullscreen {
  background: var(--bg-main, #0d1413);
  backdrop-filter: none;
}

.loading-card {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 16px;
  padding: 32px 40px;
  border-radius: 18px;
  background: var(--bg-surface, #15201e);
  border: 1px solid var(--border-color, #2c3e3a);
  box-shadow: 0 24px 60px rgba(0, 0, 0, 0.5);
}

/* Viền sáng chạy vòng quanh ô vuông bo góc 16px */
.orbit-ring {
  position: relative;
  width: 76px;
  height: 76px;
  border-radius: 18px;
  padding: 3px;
  display: grid;
  place-items: center;
  overflow: hidden;
  background: rgba(54, 130, 127, 0.2);
}

.orbit-ring::before {
  content: '';
  position: absolute;
  inset: -50%;
  background: conic-gradient(
    from 0deg,
    transparent 0deg,
    transparent 210deg,
    var(--primary-teal, #36827f) 260deg,
    var(--mint-green, #bee5bf) 330deg,
    transparent 360deg
  );
  animation: spin-ring 1.5s linear infinite;
}

.orbit-core {
  position: relative;
  z-index: 1;
  width: 100%;
  height: 100%;
  border-radius: 16px;
  background: var(--primary-teal, #36827f);
  display: grid;
  place-items: center;
  box-shadow: inset 0 0 12px rgba(0, 0, 0, 0.2);
}

.orbit-logo {
  width: 38px !important;
  height: 38px !important;
  min-width: 38px !important;
  max-width: 38px !important;
  object-fit: contain;
  display: block;
  animation: pulse-piece 1.4s ease-in-out infinite;
  filter: drop-shadow(0 3px 6px rgba(0, 0, 0, 0.35));
}

.loading-text-wrap {
  display: inline-flex;
  align-items: baseline;
  gap: 5px;
}

.loading-title {
  font-size: 14.5px;
  font-weight: 600;
  color: var(--text-primary, #e2ece9);
  letter-spacing: 0.2px;
}

.loading-dots {
  display: inline-flex;
  gap: 3px;
}

.loading-dots span {
  width: 4px;
  height: 4px;
  border-radius: 50%;
  background: var(--mint-green, #bee5bf);
  animation: dot-bounce 1.1s infinite ease-in-out;
}

.loading-dots span:nth-child(2) {
  animation-delay: 0.16s;
}

.loading-dots span:nth-child(3) {
  animation-delay: 0.32s;
}

.loading-sub {
  margin: -8px 0 0;
  font-size: 12px;
  color: var(--text-muted, #7b8a86);
}

.fade-overlay-enter-active,
.fade-overlay-leave-active {
  transition: opacity 0.22s ease;
}

.fade-overlay-enter-from,
.fade-overlay-leave-to {
  opacity: 0;
}

@keyframes spin-ring {
  to {
    transform: rotate(360deg);
  }
}

@keyframes pulse-piece {
  0%, 100% {
    transform: scale(1);
  }
  50% {
    transform: scale(1.06);
  }
}

@keyframes dot-bounce {
  0%, 80%, 100% {
    transform: translateY(0);
    opacity: 0.35;
  }
  40% {
    transform: translateY(-4px);
    opacity: 1;
  }
}
</style>