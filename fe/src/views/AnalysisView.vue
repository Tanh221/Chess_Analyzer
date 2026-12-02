<template>
  <AppLayout :user="user" @logout="handleLogout">
    <!-- TOP BAR -->
    <div class="analysis-topbar">
      <div>
        <div class="breadcrumb">GAME ANALYSIS / GAME #{{ analysis?.game_id }}</div>
        <div class="match-title">
          <strong>{{ analysis?.game?.white }} vs. {{ analysis?.game?.black }}</strong>
          <span class="result-pill">{{ analysis?.game?.result }}</span>
        </div>
      </div>
      <div class="topbar-actions">
        <button type="button" class="btn" @click="toggleEvalDetails">
          {{ showEvalDetails ? 'Hide Eval' : 'Show Eval' }}
        </button>
        <div class="engine-badge">
          <span class="dot"></span> {{ analysis?.engine_version || 'Stockfish 19' }}
        </div>
      </div>
    </div>

    <!-- THANH TIẾN ĐỘ SSE KHI ĐANG PHÂN TÍCH -->
    <div v-if="analysis && ['queued', 'running'].includes(analysis.status)" class="sse-banner card">
      <div class="sse-info">
        <span>● Analyzing game with Stockfish 19...</span>
        <strong>{{ analysis.progress }}%</strong>
      </div>
      <div class="progress-track">
        <div class="progress-fill" :style="{ width: analysis.progress + '%' }"></div>
      </div>
    </div>

    <!-- WORKSPACE 3 CỘT -->
    <div class="workspace-grid">
      <!-- CỘT TRÁI: EVAL BAR + CHESSBOARD + CONTROLS -->
      <div class="left-col">
        <div class="board-wrapper">
          <!-- Evaluation Bar dọc -->
          <div v-if="showEvalDetails" class="eval-bar" :class="{ flipped: boardOrientation === 'black' }">
            <div class="eval-black" :style="{ height: (100 - whiteWinPercent) + '%' }"></div>
            <div class="eval-white" :style="{ height: whiteWinPercent + '%' }"></div>
            <span class="eval-label" :class="whiteWinPercent >= 50 ? 'white-adv' : 'black-adv'">
              {{ formattedEvalScore }}
            </span>
          </div>

          <!-- Bàn cờ vue3-chessboard -->
          <div class="board-box">
            <TheChessboard
              :board-config="boardConfig"
              @board-created="onBoardCreated"
              @move="onBoardMove"
            />

            <!-- Huy hiệu đánh giá nước đi gắn ở góc trên phải ô đích -->
            <div
              v-if="moveBadgeOverlay"
              :key="currentPly"
              class="board-move-badge"
              :class="'badge-solid-' + moveBadgeOverlay.label"
              :style="moveBadgeOverlay.style"
            >
              {{ moveBadgeOverlay.symbol }}
            </div>
          </div>
        </div>

        <!-- Thanh điều khiển tua nước -->
        <div class="controls-bar card">
          <button class="btn" @click="flipBoard">⇄ Flip</button>
          <div class="nav-btns">
            <button class="btn" :disabled="currentPly === 0" @click="goToPly(0)">|◀</button>
            <button class="btn" :disabled="currentPly === 0" @click="goToPly(currentPly - 1)">◀</button>
            <button class="btn btn-primary" @click="togglePlay">{{ isPlaying ? '❚❚' : '▶' }}</button>
            <button class="btn" :disabled="currentPly >= moveEvals.length" @click="goToPly(currentPly + 1)">▶</button>
            <button class="btn" :disabled="currentPly >= moveEvals.length" @click="goToPly(moveEvals.length)">▶|</button>
          </div>
          <input
            type="range"
            min="0"
            :max="moveEvals.length"
            :value="currentPly"
            class="ply-slider"
            @input="goToPly(Number(($event.target as HTMLInputElement).value))"
          />
          <span class="current-move-tag">{{ currentMoveLabel }}</span>
        </div>
      </div>

      <!-- CỘT GIỮA: DANH SÁCH NƯỚC ĐI 2 CỘT -->
      <div class="center-col card">
        <div class="players-header">
          <div>
            <div class="p-name">{{ analysis?.game?.white }}</div>
            <div class="p-side">WHITE</div>
          </div>
          <div class="score-center">{{ analysis?.game?.result }}</div>
          <div style="text-align: right">
            <div class="p-name">{{ analysis?.game?.black }}</div>
            <div class="p-side">BLACK</div>
          </div>
        </div>

        <div class="legend-strip">
          <span>MOVES</span>
          <div class="legend-dots">
            <span style="color: var(--warning-yellow)">● INACCURACY</span>
            <span style="color: var(--warning-orange)">● MISTAKE</span>
            <span style="color: var(--alert-red)">● BLUNDER</span>
          </div>
        </div>

        <span v-if="analysis?.game?.opening_name" class="opening-badge">
          📖 <strong v-if="analysis.game.opening_eco">{{ analysis.game.opening_eco }}:</strong>
          {{ analysis.game.opening_name }}
        </span>

        <div class="moves-scroll">
          <div v-for="pair in movePairs" :key="pair.moveNumber" class="move-row">
            <span class="move-num">{{ pair.moveNumber }}.</span>

            <!-- Nước Trắng -->
            <div
              class="move-cell"
              :class="{ active: currentPly === pair.white?.ply }"
              @click="pair.white && goToPly(pair.white.ply)"
            >
              <span>{{ pair.white?.san }}</span>
              <span
                v-if="showInMoveList(pair.white?.label)"
                class="q-badge"
                :class="'badge-' + pair.white.label"
              >
                {{ badgeSymbol(pair.white.label) }}
              </span>
            </div>

            <!-- Nước Đen -->
            <div
              class="move-cell"
              :class="{ active: currentPly === pair.black?.ply }"
              @click="pair.black && goToPly(pair.black.ply)"
            >
              <span>{{ pair.black?.san }}</span>
              <span
                v-if="showInMoveList(pair.black?.label)"
                class="q-badge"
                :class="'badge-' + pair.black.label"
              >
                {{ badgeSymbol(pair.black.label) }}
              </span>
            </div>

            <!-- Dòng biến hóa Explore: 2 nước / dòng thẳng cột Trắng - Đen -->
            <div v-if="isExploreBranchHere(pair)" class="explore-branch-container">
              <div
                v-for="eRow in exploreMovePairs"
                :key="'exp-' + eRow.moveNumber"
                class="explore-move-row"
              >
                <span class="explore-move-num">↳ {{ eRow.moveNumber }}.</span>

                <button
                  v-if="eRow.white"
                  type="button"
                  class="explore-cell"
                  :class="{ active: exploreActiveIdx === eRow.white.idx }"
                  @click="goToExploreStep(eRow.white.idx)"
                >
                  {{ eRow.white.san }}
                </button>
                <span v-else class="explore-cell placeholder">...</span>

                <button
                  v-if="eRow.black"
                  type="button"
                  class="explore-cell"
                  :class="{ active: exploreActiveIdx === eRow.black.idx }"
                  @click="goToExploreStep(eRow.black.idx)"
                >
                  {{ eRow.black.san }}
                </button>
                <span v-else class="explore-cell"></span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- CỘT PHẢI: ACCURACY + MOVE QUALITY + POSITION EVAL -->
      <div class="right-col">
        <!-- Accuracy Card -->
        <div class="card panel-box">
          <div class="panel-title">GAME ACCURACY</div>
          <div class="acc-grid">
            <div>
              <div class="acc-side">⚪ White</div>
              <div class="acc-val" style="color: var(--mint-green)">
                {{ analysis?.white_accuracy ?? '—' }}%
              </div>
            </div>
            <div>
              <div class="acc-side">⚫ Black</div>
              <div class="acc-val">{{ analysis?.black_accuracy ?? '—' }}%</div>
            </div>
          </div>
        </div>

        <!-- Move Quality Summary -->
        <div class="card panel-box">
          <div class="panel-title-row">
            <span class="panel-title">MOVE QUALITY</span>
            <span class="panel-title">W / B</span>
          </div>
          <div class="quality-row">
            <span><span class="q-badge badge-brilliant">!!</span> Brilliant</span>
            <strong>{{ countLabel('w', 'brilliant') }} &nbsp; {{ countLabel('b', 'brilliant') }}</strong>
          </div>
          <div class="quality-row">
            <span><span class="q-badge badge-critical">!</span> Critical Move</span>
            <strong>{{ countLabel('w', 'critical') }} &nbsp; {{ countLabel('b', 'critical') }}</strong>
          </div>
          <div class="quality-row">
            <span><span class="q-badge badge-best">★</span> Best Move</span>
            <strong>{{ countLabel('w', 'best') }} &nbsp; {{ countLabel('b', 'best') }}</strong>
          </div>
          <div class="quality-row">
            <span><span class="q-badge badge-okay">✓</span> Okay Move</span>
            <strong>{{ countLabel('w', 'okay') }} &nbsp; {{ countLabel('b', 'okay') }}</strong>
          </div>
          <div class="quality-row">
            <span><span class="q-badge badge-inaccuracy">?!</span> Inaccuracies</span>
            <strong>{{ countLabel('w', 'inaccuracy') }} &nbsp; {{ countLabel('b', 'inaccuracy') }}</strong>
          </div>
          <div class="quality-row">
            <span><span class="q-badge badge-mistake">?</span> Mistakes</span>
            <strong>{{ countLabel('w', 'mistake') }} &nbsp; {{ countLabel('b', 'mistake') }}</strong>
          </div>
          <div class="quality-row">
            <span><span class="q-badge badge-blunder">??</span> Blunders</span>
            <strong>{{ countLabel('w', 'blunder') }} &nbsp; {{ countLabel('b', 'blunder') }}</strong>
          </div>
        </div>

        <!-- Position Evaluation -->
        <div v-if="showEvalDetails" class="card panel-box">
          <div class="panel-title-row">
            <span class="panel-title">POSITION EVALUATION</span>
            <span v-if="evaluatingFen" class="panel-title" style="color: var(--mint-green)">Calculating...</span>
          </div>
          <div class="big-eval">{{ formattedEvalScore }}</div>

          <div class="win-prob-labels">
            <span>White {{ Math.round(whiteWinPercent) }}%</span>
            <span>Black {{ Math.round(100 - whiteWinPercent) }}%</span>
          </div>
          <div class="win-prob-bar">
            <div class="win-white-fill" :style="{ width: whiteWinPercent + '%' }"></div>
          </div>

          <div class="best-move-box" v-if="displayedUpcomingEval?.best_move">
            <div class="panel-title">BEST MOVE</div>
            <div class="best-move-val">{{ formattedBestMove }}</div>
            <div class="pv-line">{{ formattedPv }}</div>
          </div>
        </div>
      </div>
    </div>

    <!-- BIỂU ĐỒ EVALUATION BÊN DƯỚI -->
    <section class="card chart-section">
      <div class="chart-header">
        <div>
          <strong>Evaluation</strong>
          <span class="muted" style="margin-left: 8px">Stockfish 19 · Centipawn score by half-move</span>
        </div>
        <div class="legend-dots">
          <span style="color: #26c2a3">● Brilliant</span>
          <span style="color: #3772FF">● Critical</span>
          <span style="color: #F2B84B">● Inaccuracy</span>
          <span style="color: #F97316">● Mistake</span>
          <span style="color: #F8333C">● Blunder</span>
        </div>
      </div>

      <div class="chart-container">
        <Line
          ref="evalChartRef"
          v-if="moveEvals.length"
          :data="chartData"
          :options="chartOptions"
          :plugins="[currentPlyLinePlugin]"
        />
      </div>
    </section>
  </AppLayout>
</template>

<script setup lang="ts">
import { TheChessboard } from 'vue3-chessboard';
import 'vue3-chessboard/style.css';
import { Line } from 'vue-chartjs';
import AppLayout from '@/components/AppLayout.vue';
import { useGameAnalysis } from '@/composables/useGameAnalysis';

const {
  user,
  analysis,
  currentPly,
  isPlaying,
  evalChartRef,
  boardConfig,
  moveBadgeOverlay,
  moveEvals,
  evaluatingFen,
  displayedUpcomingEval,
  formattedEvalScore,
  whiteWinPercent,
  formattedBestMove,
  formattedPv,
  movePairs,
  currentMoveLabel,
  exploreActiveIdx,
  exploreMovePairs,
  chartData,
  chartOptions,
  currentPlyLinePlugin,
  showEvalDetails,
  toggleEvalDetails,
  onBoardCreated,
  onBoardMove,
  isExploreBranchHere,
  goToExploreStep,
  badgeSymbol,
  showInMoveList,
  countLabel,
  goToPly,
  flipBoard,
  togglePlay,
  handleLogout,
  boardOrientation,
} = useGameAnalysis();
</script>

<style scoped>
.topbar-actions {
  display: flex;
  align-items: center;
  gap: 10px;
}
.analysis-grid {
  display: grid;
  grid-template-columns: minmax(520px, 1.35fr) minmax(300px, 1fr) 320px;
  gap: 20px;
  align-items: stretch;
}
.left-col {
  display: flex;
  flex-direction: column;
  width: 100%;
}
.board-row {
  display: flex;
  align-items: stretch;
  gap: 10px;
  width: 100%;
}
.analysis-topbar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 14px;
}
.breadcrumb {
  font-size: 11px;
  color: var(--text-muted);
}
.match-title {
  display: flex;
  align-items: center;
  gap: 10px;
  font-size: 18px;
}
.result-pill {
  font-size: 12px;
  padding: 2px 8px;
  border-radius: 6px;
  background: var(--bg-surface-2);
  border: 1px solid var(--border-color);
}
.engine-badge {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 6px 12px;
  background: var(--bg-surface);
  border: 1px solid var(--border-color);
  border-radius: 999px;
  font-size: 12px;
}
.engine-badge .dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--mint-green);
}
.sse-banner {
  padding: 10px 14px;
  margin-bottom: 14px;
}
.sse-info {
  display: flex;
  justify-content: space-between;
  font-size: 12px;
  margin-bottom: 6px;
  color: var(--electric-blue);
}
.progress-track {
  height: 6px;
  background: var(--bg-main);
  border-radius: 4px;
  overflow: hidden;
}
.progress-fill {
  height: 100%;
  background: var(--electric-blue);
  transition: width 0.3s ease;
}
.workspace-grid {
  display: grid;
  grid-template-columns: 1.35fr 0.75fr 0.7fr;
  gap: 16px;
  margin-bottom: 16px;
}
.board-wrapper {
  display: flex;
  gap: 10px;
  align-items: stretch;
}
.eval-bar {
  position: relative;
  width: 26px;
  flex-shrink: 0;
  border-radius: 6px;
  overflow: hidden;
  border: 1px solid var(--border-color);
  display: flex;
  flex-direction: column;
}

/* Khi xoay bàn cờ sang bên Đen: Đen nằm dưới, Trắng nằm trên */
.eval-bar.flipped {
  flex-direction: column-reverse;
}

.eval-bar.flipped .eval-label.white-adv {
  top: 12px;
  bottom: auto;
}

.eval-bar.flipped .eval-label.black-adv {
  bottom: 12px;
  top: auto;
}
.eval-black {
  background: #1d2423;
  transition: height 0.3s ease;
}
.eval-white {
  background: #f5f7f6;
  transition: height 0.3s ease;
}
.eval-label {
  position: absolute;
  left: 50%;
  font-size: 10px;
  font-weight: 800;
  white-space: nowrap;
  pointer-events: none;
}
.eval-label.white-adv {
  bottom: 12px;
  transform: translateX(-50%) rotate(-90deg);
  color: #111817;
}
.eval-label.black-adv {
  top: 12px;
  transform: translateX(-50%) rotate(-90deg);
  color: #F5F7F6;
}
.eval-label.dark {
  color: #111817;
}
.board-box {
  position: relative;
  flex: 1;
  aspect-ratio: 1 / 1;
  width: 100%;
  max-width: 680px;
}
.board-box :deep(.main-wrap),
.board-box :deep(cg-container) {
  width: 100% !important;
  height: 100% !important;
}
.board-move-badge {
  position: absolute;
  width: 24px;
  height: 24px;
  border-radius: 50%;
  display: grid;
  place-items: center;
  font-size: 12px;
  font-weight: 800;
  color: #ffffff;
  transform: translate(-85%, 15%);
  z-index: 50;
  pointer-events: none;
  box-shadow: 0 2px 6px rgba(0, 0, 0, 0.65);
  border: 2px solid #111817;
}
.badge-solid-brilliant  { background-color: #26c2a3; }
.badge-solid-critical   { background-color: #3772FF; }
.badge-solid-best       { background-color: #45c226; }
.badge-solid-okay       { background-color: #71de57; color: #111817; }
.badge-solid-inaccuracy { background-color: #F2B84B; color: #111817; }
.badge-solid-mistake    { background-color: #F97316; }
.badge-solid-blunder    { background-color: #F8333C; }
.controls-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 10px 14px;
  margin-top: 12px;
  width: 100%;
  max-width: 716px;
}
.controls-bar input[type="range"] {
  flex: 1;
  min-width: 120px;
}
.nav-btns {
  display: flex;
  gap: 4px;
}
.ply-slider {
  flex: 1;
  accent-color: var(--electric-blue);
}
.current-move-tag {
  font-weight: 600;
  font-size: 13px;
  min-width: 60px;
  text-align: right;
}
.center-col {
  display: flex;
  flex-direction: column;
  max-height: 540px;
}
.players-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 12px 14px;
  border-bottom: 1px solid var(--border-color);
}
.p-name {
  font-weight: 600;
}
.p-side {
  font-size: 10px;
  color: var(--text-muted);
}
.legend-strip {
  display: flex;
  justify-content: space-between;
  padding: 6px 14px;
  font-size: 10px;
  color: var(--text-muted);
  border-bottom: 1px solid var(--border-color);
}
.legend-dots {
  display: flex;
  gap: 8px;
}
.moves-scroll {
  flex: 1;
  overflow-y: auto;
  padding: 6px;
}
.move-row {
  display: grid;
  grid-template-columns: 36px 1fr 1fr;
  align-items: center;
  padding: 2px 6px;
}
.move-num {
  color: var(--text-muted);
  font-size: 12px;
}
.move-cell {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 5px 8px;
  border-radius: 6px;
  cursor: pointer;
  font-weight: 500;
}
.move-cell:hover {
  background: var(--bg-surface-2);
}
.move-cell.active {
  background: rgba(55, 114, 255, 0.2);
  border: 1px solid var(--electric-blue);
}
.moves-panel {
  display: flex;
  flex-direction: column;
  height: 100%;
  max-height: 740px;
}
.q-badge {
  font-size: 10px;
  font-weight: 700;
  padding: 1px 5px;
  border-radius: 4px;
}
.right-col {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.panel-box {
  padding: 14px;
}
.panel-title {
  font-size: 11px;
  font-weight: 600;
  color: var(--text-muted);
  letter-spacing: 0.5px;
  margin-bottom: 8px;
}
.panel-title-row {
  display: flex;
  justify-content: space-between;
}
.acc-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
}
.acc-val {
  font-size: 24px;
  font-weight: 700;
}
.quality-row {
  display: flex;
  justify-content: space-between;
  padding: 6px 0;
  border-bottom: 1px solid rgba(52, 68, 64, 0.4);
}
.big-eval {
  font-size: 26px;
  font-weight: 700;
  color: var(--mint-green);
}
.win-prob-labels {
  display: flex;
  justify-content: space-between;
  font-size: 11px;
  color: var(--text-secondary);
  margin: 8px 0 4px;
}
.win-prob-bar {
  height: 6px;
  background: #2c3836;
  border-radius: 4px;
  overflow: hidden;
}
.win-white-fill {
  height: 100%;
  background: var(--mint-green);
  transition: width 0.3s ease;
}
.best-move-box {
  margin-top: 14px;
  padding-top: 12px;
  border-top: 1px solid var(--border-color);
}
.best-move-val {
  font-size: 16px;
  font-weight: 700;
  color: var(--mint-green);
}
.pv-line {
  font-family: monospace;
  font-size: 12px;
  color: var(--text-secondary);
  margin-top: 4px;
}
.chart-section {
  padding: 16px;
}
.chart-header {
  display: flex;
  justify-content: space-between;
  margin-bottom: 10px;
}
.chart-container {
  height: 150px;
}
.key-moments-bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-top: 14px;
  padding-top: 12px;
  border-top: 1px solid var(--border-color);
}
.km-title {
  font-size: 11px;
  font-weight: 600;
  color: var(--text-muted);
  margin-right: 4px;
}
.km-chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 10px;
  border-radius: 6px;
  background: var(--bg-main);
  border: 1px solid var(--border-color);
  color: var(--text-primary);
  font-size: 12px;
  font-weight: 500;
  cursor: pointer;
  transition: all 0.15s ease;
}
.km-chip:hover {
  border-color: var(--text-secondary);
  background: var(--bg-surface-2);
}
.explore-branch-icon {
  color: var(--mint-green, #BEE5BF);
  font-size: 13px;
  line-height: 22px;
  user-select: none;
}
.explore-branch-moves {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}
.explore-branch-container {
  grid-column: 1 / -1;
  width: 100%;
  box-sizing: border-box;
  background: rgba(190, 229, 191, 0.05);
  border-left: 2px solid var(--mint-green, #BEE5BF);
  border-top: 1px solid rgba(255, 255, 255, 0.05);
  border-bottom: 1px solid rgba(255, 255, 255, 0.05);
  padding: 4px 0;
}
.explore-move-row {
  display: grid;
  grid-template-columns: 48px 1fr 1fr;
  align-items: center;
  padding: 2px 12px;
  gap: 6px;
}
.explore-move-num {
  color: var(--mint-green, #BEE5BF);
  font-size: 12px;
  font-weight: 500;
  user-select: none;
}
.explore-cell {
  text-align: left;
  background: transparent;
  border: 1px solid transparent;
  border-radius: 5px;
  color: #d8e2dc;
  font-size: 13.5px;
  font-family: inherit;
  padding: 4px 10px;
  cursor: pointer;
  transition: all 0.12s ease;
}
.explore-cell:hover:not(.placeholder) {
  background: rgba(255, 255, 255, 0.07);
  color: #ffffff;
}
.explore-cell.active {
  background: rgba(55, 114, 255, 0.22);
  border-color: #3772FF;
  color: #ffffff;
  font-weight: 600;
}
.explore-cell.placeholder {
  color: rgba(255, 255, 255, 0.35);
  cursor: default;
}
.badge-book,
.badge-solid-book {
  background-color: #a88865;
  color: #ffffff;
}
.opening-badge {
  margin-left: 10px;
  padding: 3px 10px;
  border-radius: 6px;
  font-size: 12.5px;
  background: rgba(168, 136, 101, 0.16);
  border: 1px solid rgba(168, 136, 101, 0.4);
  color: #d6b894;
}
.km-chip.active {
  border-color: var(--electric-blue);
  background: rgba(55, 114, 255, 0.18);
}
@media (max-width: 1280px) {
  .analysis-grid {
    grid-template-columns: minmax(440px, 1.2fr) minmax(260px, 1fr) 290px;
    gap: 14px;
  }
}
@media (max-width: 1024px) {
  .analysis-grid {
    grid-template-columns: 1fr;
  }
  .board-box {
    max-width: 560px;
  }
  .controls-bar {
    max-width: 596px;
  }
}
</style>