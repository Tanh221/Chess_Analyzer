<template>
  <AppLayout :user="user" @logout="handleLogout">
    <div class="board-workspace">
      <!-- CỘT TRÁI: EVAL BAR + BÀN CỜ FULL CHIỀU CAO MÀN HÌNH -->
      <div class="board-stage">
        <div
          v-if="showEvalDetails"
          class="eval-bar-vertical"
          :class="{ flipped: boardOrientation === 'black' }"
        >
          <div class="eval-white-fill" :style="{ height: whiteWinPercent + '%' }"></div>
          <span class="eval-score-tag" :class="whiteWinPercent >= 50 ? 'on-white' : 'on-black'">
            {{ formattedEvalScore }}
          </span>
        </div>

        <div class="big-board-wrap">
          <TheChessboard
            :board-config="boardConfig"
            @board-created="onBoardCreated"
            @move="onBoardMove"
          />
        </div>
      </div>

      <!-- CỘT PHẢI: ĐIỀU KHIỂN + BIÊN BẢN (TRÊN) + ĐÁNH GIÁ STOCKFISH (DƯỚI) -->
      <aside class="right-sidebar">
        <!-- Thanh trạng thái & nút điều khiển bàn cờ -->
        <div class="card control-bar">
          <span class="turn-text">
            {{ isGameOver ? gameOverText : (currentTurn === 'w' ? 'White to move' : 'Black to move') }}
          </span>
          <div class="board-actions">
            <button
              type="button"
              class="btn"
              title="Toggle Eval Bar & Stockfish"
              @click="toggleEvalDetails"
            >
              {{ showEvalDetails ? 'Eval: ON' : 'Eval: OFF' }}
            </button>
            <button type="button" class="btn" title="Flip board" @click="flipBoard">
              ⇅ Flip
            </button>
            <button
              type="button"
              class="btn"
              title="Undo last move (←)"
              :disabled="moves.length === 0"
              @click="undoMove"
            >
              ← Undo
            </button>
            <button
              type="button"
              class="btn"
              title="Reset"
              :disabled="moves.length === 0"
              @click="resetBoard"
            >
              ↺ Reset
            </button>
          </div>
        </div>

        <!-- NỬA TRÊN: BIÊN BẢN NƯỚC ĐI -->
        <section class="card moves-panel">
          <div class="panel-header">
            <span class="panel-title">📝 MOVE LIST</span>
            <span class="muted">{{ moves.length }} plies</span>
          </div>

          <div ref="moveListRef" class="moves-scroll">
            <div v-if="movePairs.length === 0" class="empty-moves">
              Kéo quân trên bàn cờ bên trái để bắt đầu ghi biên bản và phân tích...
            </div>

            <div v-for="pair in movePairs" :key="pair.moveNumber" class="move-row">
              <span class="move-num">{{ pair.moveNumber }}.</span>
              <span class="move-cell" :class="{ latest: pair.whiteIdx === moves.length - 1 }">
                {{ pair.white || '' }}
              </span>
              <span class="move-cell" :class="{ latest: pair.blackIdx === moves.length - 1 }">
                {{ pair.black || '' }}
              </span>
            </div>
          </div>
        </section>

        <!-- NỬA DƯỚI: ĐÁNH GIÁ STOCKFISH -->
        <section v-if="showEvalDetails" class="card engine-panel">
          <div class="panel-header">
            <span class="panel-title">♞ STOCKFISH 19 EVALUATION</span>
            <span v-if="evaluating" class="eval-spinner">Calculating...</span>
            <span v-else class="depth-tag">Depth {{ evalData?.depth || 14 }}</span>
          </div>

          <div class="eval-summary-box">
            <div class="eval-big-score">{{ formattedEvalScore }}</div>
            <div class="eval-best-block">
              <div class="muted-label">BEST MOVE</div>
              <div class="best-move-san">{{ formattedBestMove }}</div>
            </div>
          </div>

          <div class="pv-box">
            <div class="muted-label">ENGINE LINE (PV)</div>
            <div class="pv-text">{{ formattedPv || '—' }}</div>
          </div>
        </section>
      </aside>
    </div>
  </AppLayout>
</template>

<script setup lang="ts">
import { TheChessboard } from 'vue3-chessboard';
import 'vue3-chessboard/style.css';
import AppLayout from '@/components/AppLayout.vue';
import { useBoardSandbox } from '@/composables/useBoardSandbox';

const {
  user,
  boardConfig,
  boardOrientation,
  moves,
  movePairs,
  currentTurn,
  isGameOver,
  gameOverText,
  evalData,
  evaluating,
  whiteWinPercent,
  formattedEvalScore,
  formattedBestMove,
  formattedPv,
  moveListRef,
  showEvalDetails,
  toggleEvalDetails,
  onBoardCreated,
  onBoardMove,
  undoMove,
  resetBoard,
  flipBoard,
  handleLogout,
} = useBoardSandbox();
</script>

<style scoped>
.board-workspace {
  display: grid;
  grid-template-columns: auto minmax(340px, 1fr);
  gap: 20px;
  height: calc(100vh - 32px);
  align-items: stretch;
}

.board-stage {
  display: flex;
  align-items: stretch;
  justify-content: flex-start;
  gap: 10px;
  height: 100%;
  min-height: 0;
}

.eval-bar-vertical {
  width: 28px;
  height: calc(100vh - 32px);
  background: #1e2221;
  border: 1px solid var(--border-color);
  border-radius: 6px;
  position: relative;
  overflow: hidden;
  display: flex;
  flex-direction: column;
  justify-content: flex-end;
  flex-shrink: 0;
}

/* Khi bàn cờ xoay sang Đen: phần Trắng dồn lên trên, phần Đen ở dưới */
.eval-bar-vertical.flipped {
  flex-direction: column-reverse;
  justify-content: flex-start;
}

.eval-bar-vertical.flipped .eval-score-tag.on-white {
  top: 4px;
  bottom: auto;
}

.eval-bar-vertical.flipped .eval-score-tag.on-black {
  bottom: 4px;
  top: auto;
}

.eval-white-fill {
  width: 100%;
  background: #e8ecea;
  transition: height 0.28s ease;
}

.eval-score-tag {
  position: absolute;
  left: 50%;
  transform: translateX(-50%);
  font-size: 10px;
  font-weight: 700;
  padding: 3px 0;
  user-select: none;
}

.eval-score-tag.on-white {
  bottom: 4px;
  color: #121615;
}

.eval-score-tag.on-black {
  top: 4px;
  color: #f1f5f3;
}

.big-board-wrap {
  width: min(calc(100vh - 32px), calc(100vw - 620px));
  height: min(calc(100vh - 32px), calc(100vw - 620px));
  aspect-ratio: 1 / 1;
  flex-shrink: 0;
}

.big-board-wrap :deep(.main-wrap),
.big-board-wrap :deep(.main-board),
.big-board-wrap :deep(cg-wrap),
.big-board-wrap :deep(cg-container) {
  width: 100% !important;
  height: 100% !important;
  max-width: none !important;
  max-height: none !important;
}

.right-sidebar {
  display: flex;
  flex-direction: column;
  gap: 14px;
  height: 100%;
  min-height: 0;
}

.control-bar {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 10px 14px;
  flex-shrink: 0;
}

.turn-text {
  font-size: 13.5px;
  color: var(--mint-green);
  font-weight: 600;
}

.board-actions {
  display: flex;
  gap: 6px;
}

.moves-panel {
  flex: 1;
  display: flex;
  flex-direction: column;
  min-height: 0;
  padding: 14px 16px;
}

.panel-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding-bottom: 10px;
  border-bottom: 1px solid var(--border-color);
  margin-bottom: 10px;
}

.panel-title {
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.6px;
  color: var(--text-secondary);
}

.moves-scroll {
  flex: 1;
  overflow-y: auto;
  padding-right: 4px;
}

.empty-moves {
  height: 100%;
  display: grid;
  place-items: center;
  text-align: center;
  color: var(--text-muted);
  font-size: 13px;
  padding: 24px;
}

.move-row {
  display: grid;
  grid-template-columns: 44px 1fr 1fr;
  align-items: center;
  padding: 5px 8px;
  border-radius: 6px;
  font-size: 14px;
}

.move-row:nth-child(odd) {
  background: rgba(255, 255, 255, 0.02);
}

.move-num {
  color: var(--text-muted);
  font-size: 12.5px;
}

.move-cell {
  padding: 3px 8px;
  border-radius: 5px;
  font-weight: 500;
}

.move-cell.latest {
  background: rgba(55, 114, 255, 0.22);
  border: 1px solid var(--electric-blue);
  color: #ffffff;
  font-weight: 600;
}

.engine-panel {
  padding: 14px 16px;
  flex-shrink: 0;
}

.eval-spinner {
  font-size: 11.5px;
  color: var(--mint-green);
}

.depth-tag {
  font-size: 11px;
  color: var(--text-muted);
  background: var(--bg-main);
  padding: 2px 8px;
  border-radius: 5px;
  border: 1px solid var(--border-color);
}

.eval-summary-box {
  display: flex;
  align-items: center;
  justify-content: space-between;
  background: var(--bg-main);
  border: 1px solid var(--border-color);
  border-radius: 10px;
  padding: 10px 14px;
  margin-bottom: 10px;
}

.eval-big-score {
  font-size: 26px;
  font-weight: 700;
  color: var(--mint-green);
  font-variant-numeric: tabular-nums;
}

.eval-best-block {
  text-align: right;
}

.muted-label {
  font-size: 10.5px;
  font-weight: 600;
  letter-spacing: 0.5px;
  color: var(--text-muted);
  margin-bottom: 2px;
}

.best-move-san {
  font-size: 17px;
  font-weight: 700;
  color: #ffffff;
}

.pv-box {
  background: var(--bg-main);
  border: 1px solid var(--border-color);
  border-radius: 10px;
  padding: 10px 14px;
}

.pv-text {
  font-size: 13px;
  color: var(--text-secondary);
  line-height: 1.5;
  min-height: 36px;
}
</style>