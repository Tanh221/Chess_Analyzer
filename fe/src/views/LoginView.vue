<template>
  <div class="auth-page">
    <!-- CỘT TRÁI: BRANDING + HERO + BÀN CỜ MINH HỌA -->
    <div class="hero-side">
      <div class="grid-overlay"></div>

      <header class="hero-header">
        <div class="brand">
          <div class="brand-icon">♞</div>
          <span class="brand-name">Chess<span class="accent">Analyzer</span></span>
        </div>
      </header>

      <div class="hero-content">
        <div class="eyebrow"> POST-GAME ANALYSIS WORKSTATION</div>
        <h1 class="hero-title">
          See the game<br />
          you <span class="mint">could</span> have<br />
          played.
        </h1>
        <p class="hero-desc">
          Engine-powered analysis that turns every game into a clear path forward. Review your
          decisions, understand your mistakes, and improve faster.
        </p>

        <div class="feature-pills">
          <div class="f-pill">
            <span class="f-icon">📊</span>
            <div>
              <div class="f-title">Deep game analysis</div>
              <div class="f-sub">Stockfish 19 evaluation on every move</div>
            </div>
          </div>
          <div class="f-pill">
            <span class="f-icon">🛡</span>
            <div>
              <div class="f-title">Your games, always private</div>
              <div class="f-sub">Securely saved and ready when you are</div>
            </div>
          </div>
        </div>
      </div>

      <!-- Bàn cờ minh họa nghiêng góc dưới -->
      <div class="preview-board-wrap">
        <div class="floating-badges">
          <div class="float-card">
            <span class="float-lbl">POSITION EVALUATION</span>
            <strong class="mint">+1.42</strong>
          </div>
          <div class="float-card">
            <span class="float-lbl">BEST MOVE</span>
            <strong>♞ Nf3</strong>
          </div>
        </div>

        <div class="mini-board">
          <div
            v-for="(piece, idx) in previewSquares"
            :key="idx"
            class="sq"
            :class="isLightSquare(idx) ? 'light' : 'dark'"
          >
            <span v-if="piece" class="piece" :class="piece === piece.toUpperCase() ? 'w' : 'b'">
              {{ pieceSymbol(piece) }}
            </span>
          </div>
          <!-- Mũi tên xanh minh họa -->
          <svg class="best-arrow" viewBox="0 0 100 100">
            <defs>
              <marker id="arrowhead" markerWidth="6" markerHeight="6" refX="3" refY="3" orient="auto">
                <polygon points="0 0, 6 3, 0 6" fill="#4CAF7A" />
              </marker>
            </defs>
            <line
              x1="31"
              y1="80"
              x2="66"
              y2="25"
              stroke="#4CAF7A"
              stroke-width="3.5"
              stroke-linecap="round"
              marker-end="url(#arrowhead)"
            />
          </svg>
        </div>
      </div>

      <footer class="hero-footer">
        <span>POWERED BY <strong>STOCKFISH 19</strong></span>
        <span>ACCURATE · PRIVATE · INSTANT</span>
      </footer>
    </div>

    <!-- CỘT PHẢI: FORM ĐĂNG NHẬP / ĐĂNG KÝ -->
    <div class="form-side">
      <div class="form-container">
        <!-- Switch Tabs -->
        <div class="tab-switcher">
          <button
            type="button"
            class="tab-btn"
            :class="{ active: mode === 'login' }"
            @click="switchMode('login')"
          >
            Log in
          </button>
          <button
            type="button"
            class="tab-btn"
            :class="{ active: mode === 'register' }"
            @click="switchMode('register')"
          >
            Create account
          </button>
        </div>

        <!-- Headings -->
        <div class="form-head">
          <div class="eyebrow">{{ mode === 'login' ? 'WELCOME BACK' : 'JOIN CHESSANALYZER' }}</div>
          <h2>{{ mode === 'login' ? 'Continue your analysis' : 'Start improving today' }}</h2>
          <p class="muted">
            {{
              mode === 'login'
                ? 'Log in to access your saved games and analysis history.'
                : 'Create a free account to save and analyze your games.'
            }}
          </p>
        </div>

        <!-- Alert lỗi -->
        <div v-if="errorMsg" class="error-banner">{{ errorMsg }}</div>

        <!-- Form -->
        <form @submit.prevent="handleSubmit" class="auth-form">
          <div v-if="mode === 'register'" class="field-group">
            <label>Display name</label>
            <div class="input-box">
              <span class="in-icon">👤</span>
              <input v-model="name" type="text" placeholder="How should we call you?" required />
            </div>
          </div>

          <div class="field-group">
            <label>Email address</label>
            <div class="input-box">
              <span class="in-icon">✉</span>
              <input v-model="email" type="email" placeholder="you@example.com" required />
            </div>
          </div>

          <div class="field-group">
            <label>Password</label>
            <div class="input-box">
              <span class="in-icon">🔒</span>
              <input
                v-model="password"
                :type="showPassword ? 'text' : 'password'"
                :placeholder="mode === 'login' ? 'Enter your password' : 'At least 6 characters'"
                minlength="6"
                required
              />
              <button type="button" class="eye-btn" @click="showPassword = !showPassword">
                {{ showPassword ? '🙈' : '👁' }}
              </button>
            </div>
          </div>

          <!-- Options row -->
          <div v-if="mode === 'login'" class="options-row">
            <label class="checkbox-lbl">
              <input v-model="rememberMe" type="checkbox" />
              <span>Remember me</span>
            </label>
            <a href="#" class="link-muted" @click.prevent>Forgot password?</a>
          </div>

          <div v-else class="options-row">
            <label class="checkbox-lbl">
              <input v-model="agreeTerms" type="checkbox" required />
              <span>
                I agree to the <a href="#" class="link-teal" @click.prevent>Terms of Service</a> and
                <a href="#" class="link-teal" @click.prevent>Privacy Policy</a>.
              </span>
            </label>
          </div>

          <button type="submit" class="btn btn-primary submit-btn" :disabled="loading">
            {{
              loading
                ? 'Please wait...'
                : mode === 'login'
                  ? 'Log in to ChessAnalyzer  →'
                  : 'Create free account  →'
            }}
          </button>
        </form>

        <div class="switch-footer">
          <template v-if="mode === 'login'">
            New to ChessAnalyzer?
            <a href="#" class="link-teal" @click.prevent="switchMode('register')">Create an account</a>
          </template>
          <template v-else>
            Already have an account?
            <a href="#" class="link-teal" @click.prevent="switchMode('login')">Log in</a>
          </template>
        </div>
      </div>

      <footer class="form-bottom-bar">
        <span>ChessAnalyzer designed by Tanh</span>
        <div class="bottom-links"></div>
      </footer>
    </div>
  </div>
</template>

<script setup lang="ts">
import { useAuthForm } from '@/composables/useAuthForm';

const {
  mode,
  name,
  email,
  password,
  showPassword,
  rememberMe,
  agreeTerms,
  loading,
  errorMsg,
  previewSquares,
  switchMode,
  handleSubmit,
  isLightSquare,
  pieceSymbol,
} = useAuthForm();
</script>

<style scoped>
.auth-page {
  display: grid;
  grid-template-columns: 1.1fr 0.9fr;
  min-height: 100vh;
  background-color: var(--bg-main);
  overflow: hidden;
}

/* --- CỘT TRÁI --- */
.hero-side {
  position: relative;
  padding: 28px 48px;
  border-right: 1px solid var(--border-color);
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  overflow: hidden;
}
.grid-overlay {
  position: absolute;
  inset: 0;
  background-image: linear-gradient(to right, rgba(52, 68, 64, 0.22) 1px, transparent 1px),
    linear-gradient(to bottom, rgba(52, 68, 64, 0.22) 1px, transparent 1px);
  background-size: 48px 48px;
  pointer-events: none;
}
.hero-header {
  position: relative;
  z-index: 2;
  padding-bottom: 18px;
  border-bottom: 1px solid rgba(52, 68, 64, 0.6);
}
.brand {
  display: flex;
  align-items: center;
  gap: 10px;
}
.brand-icon {
  width: 30px;
  height: 30px;
  background: var(--primary-teal);
  border-radius: 8px;
  display: grid;
  place-items: center;
  font-size: 18px;
}
.brand-name {
  font-weight: 700;
  font-size: 16px;
}
.brand-name .accent {
  color: var(--mint-green);
}
.hero-content {
  position: relative;
  z-index: 2;
  max-width: 500px;
  margin-top: 24px;
}
.eyebrow {
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 1px;
  color: var(--primary-teal);
  margin-bottom: 12px;
}
.hero-title {
  font-family: Georgia, 'Times New Roman', serif;
  font-size: 48px;
  line-height: 1.08;
  font-weight: 700;
  margin-bottom: 16px;
}
.mint {
  color: var(--mint-green);
}
.hero-desc {
  color: var(--text-secondary);
  font-size: 14px;
  line-height: 1.6;
  margin-bottom: 24px;
}
.feature-pills {
  display: flex;
  gap: 20px;
}
.f-pill {
  display: flex;
  align-items: flex-start;
  gap: 10px;
}
.f-icon {
  width: 32px;
  height: 32px;
  border-radius: 8px;
  background: var(--bg-surface);
  border: 1px solid var(--border-color);
  display: grid;
  place-items: center;
  font-size: 14px;
  flex-shrink: 0;
}
.f-title {
  font-size: 12px;
  font-weight: 600;
}
.f-sub {
  font-size: 11px;
  color: var(--text-muted);
}

/* Bàn cờ minh họa nghiêng */
.preview-board-wrap {
  position: relative;
  z-index: 2;
  align-self: flex-end;
  margin-right: -12px;
  margin-bottom: -36px;
  transform: rotate(-12.5deg);
  transition: transform 0.25s ease;
}
.preview-board-wrap:hover {
  transform: rotate(-2deg) scale(1.015);
}
.floating-badges {
  display: flex;
  gap: 10px;
  margin-bottom: 10px;
}
.float-card {
  background: var(--bg-surface);
  border: 1px solid var(--border-color);
  border-radius: 10px;
  padding: 8px 14px;
  display: flex;
  flex-direction: column;
  font-size: 15px;
  box-shadow: 0 8px 20px rgba(0, 0, 0, 0.35);
}
.float-lbl {
  font-size: 10px;
  color: var(--text-muted);
  letter-spacing: 0.6px;
  margin-bottom: 2px;
}
.mini-board {
  position: relative;
  width: 640px;
  height: 640px;
  display: grid;
  grid-template-columns: repeat(8, 1fr);
  grid-template-rows: repeat(8, 1fr);
  border: 8px solid #1e2826;
  border-radius: 12px;
  box-shadow: 0 24px 50px rgba(0, 0, 0, 0.6);
}
.sq {
  display: grid;
  place-items: center;
  font-size: 32px;
  line-height: 1;
  user-select: none;
}
.sq.light {
  background: var(--board-light);
}
.sq.dark {
  background: var(--board-dark);
}
.piece.w {
  color: #fff;
  text-shadow: 0 1px 3px rgba(0, 0, 0, 0.7);
}
.piece.b {
  color: #161b1a;
}
.best-arrow {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  pointer-events: none;
  display: none;
}
.hero-footer {
  position: relative;
  z-index: 2;
  display: flex;
  justify-content: space-between;
  font-size: 10px;
  color: var(--text-muted);
  letter-spacing: 0.6px;
}

/* --- CỘT PHẢI --- */
.form-side {
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  padding: 28px 48px;
}
.form-container {
  width: 100%;
  max-width: 380px;
  margin: auto;
}
.tab-switcher {
  display: grid;
  grid-template-columns: 1fr 1fr;
  background: var(--bg-surface);
  border: 1px solid var(--border-color);
  border-radius: 10px;
  padding: 4px;
  margin-bottom: 28px;
}
.tab-btn {
  padding: 8px;
  border: none;
  border-radius: 7px;
  background: transparent;
  color: var(--text-secondary);
  font-weight: 600;
  font-size: 13px;
  cursor: pointer;
  transition: all 0.15s;
}
.tab-btn.active {
  background: var(--bg-surface-2);
  color: var(--text-primary);
  border: 1px solid var(--border-color);
}
.form-head h2 {
  font-size: 24px;
  margin-bottom: 6px;
}
.muted {
  color: var(--text-secondary);
  font-size: 13px;
  margin-bottom: 22px;
}
.error-banner {
  background: rgba(248, 51, 60, 0.15);
  border: 1px solid var(--alert-red);
  color: #ff8a90;
  padding: 10px 12px;
  border-radius: 8px;
  font-size: 13px;
  margin-bottom: 16px;
}
.auth-form {
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.field-group label {
  display: block;
  font-size: 12px;
  font-weight: 600;
  margin-bottom: 6px;
  color: var(--text-primary);
}
.input-box {
  display: flex;
  align-items: center;
  background: var(--bg-surface);
  border: 1px solid var(--border-color);
  border-radius: 8px;
  padding: 0 12px;
  transition: border-color 0.15s;
}
.input-box:focus-within {
  border-color: var(--primary-teal);
}
.in-icon {
  color: var(--text-muted);
  margin-right: 10px;
  font-size: 14px;
}
.input-box input {
  flex: 1;
  background: transparent;
  border: none;
  padding: 11px 0;
  color: var(--text-primary);
  font-size: 13px;
}
.input-box input:focus {
  outline: none;
}
.eye-btn {
  background: transparent;
  border: none;
  color: var(--text-muted);
  cursor: pointer;
}
.options-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  font-size: 12px;
}
.checkbox-lbl {
  display: flex;
  align-items: center;
  gap: 8px;
  color: var(--text-secondary);
  cursor: pointer;
}
.checkbox-lbl input {
  accent-color: var(--primary-teal);
}
.link-muted {
  color: var(--text-secondary);
  text-decoration: none;
}
.link-teal {
  color: var(--mint-green);
  text-decoration: none;
  font-weight: 600;
}
.submit-btn {
  width: 100%;
  padding: 11px;
  font-size: 14px;
  font-weight: 600;
  margin-top: 4px;
}
.switch-footer {
  text-align: center;
  font-size: 13px;
  color: var(--text-secondary);
  margin-top: 22px;
}
.form-bottom-bar {
  display: flex;
  justify-content: space-between;
  font-size: 11px;
  color: var(--text-muted);
}
.bottom-links {
  display: flex;
  gap: 14px;
}

@media (max-width: 960px) {
  .auth-page {
    grid-template-columns: 1fr;
  }
  .hero-side {
    display: none;
  }
}
</style>