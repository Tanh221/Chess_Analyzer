import { ref, computed, onMounted, onUnmounted, nextTick } from 'vue';
import { useRouter } from 'vue-router';
import { Chess } from 'chess.js';
import api from '@/api/axios';
import { setAuthState } from '@/router';

export interface MoveRecord {
  san: string;
  fen: string;
  evalData: any | null;
}

const START_FEN = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';

export function useBoardSandbox() {
  const router = useRouter();
  const user = ref<any>(null);
  const boardApi = ref<any>(null);
  const boardOrientation = ref<'white' | 'black'>('white');
  const moves = ref<MoveRecord[]>([]);
  const currentFen = ref<string>(START_FEN);
  const evalData = ref<any>(null);
  const evaluating = ref<boolean>(false);
  const moveListRef = ref<HTMLElement | null>(null);
  let isSyncingBoard = false;
  const fenCache = new Map<string, any>();
  const showEvalDetails = ref<boolean>(true);

  const boardConfig = ref<any>({
    fen: START_FEN,
    orientation: 'white',
    coordinates: true,
    movable: {
      free: false,
      color: 'both',
      showDests: true,
    },
    drawable: {
      enabled: true,
      visible: true,
      autoShapes: [],
    },
  });

  const chessState = computed(() => {
    const c = new Chess();
    for (const m of moves.value) {
      c.move(m.san);
    }
    return c;
  });

  const currentTurn = computed(() => chessState.value.turn());
  const isGameOver = computed(() => chessState.value.isGameOver());

  const gameOverText = computed(() => {
    const c = chessState.value;
    if (c.isCheckmate()) return c.turn() === 'w' ? 'Checkmate · Black wins' : 'Checkmate · White wins';
    if (c.isStalemate()) return 'Draw · Stalemate';
    if (c.isThreefoldRepetition()) return 'Draw · Repetition';
    if (c.isInsufficientMaterial()) return 'Draw · Insufficient material';
    return 'Game Over';
  });

  const movePairs = computed(() => {
    const pairs: Array<{
      moveNumber: number;
      white: string | null;
      whiteIdx: number;
      black: string | null;
      blackIdx: number;
    }> = [];

    for (let i = 0; i < moves.value.length; i += 2) {
      pairs.push({
        moveNumber: Math.floor(i / 2) + 1,
        white: moves.value[i]?.san || null,
        whiteIdx: i,
        black: moves.value[i + 1]?.san || null,
        blackIdx: i + 1,
      });
    }
    return pairs;
  });

  const drawBestMoveArrow = (bestMoveUci?: string) => {
    if (!boardApi.value) return;

    if (!showEvalDetails.value) {
      boardApi.value.setConfig({
        drawable: { autoShapes: [], shapes: [] },
      });
      return;
    }

    if (bestMoveUci && bestMoveUci.length >= 4) {
      boardApi.value.setConfig({
        drawable: {
          enabled: true,
          visible: true,
          autoShapes: [
            {
              orig: bestMoveUci.slice(0, 2),
              dest: bestMoveUci.slice(2, 4),
              brush: 'green',
            },
          ],
        },
      });
    } else {
      boardApi.value.setConfig({
        drawable: { autoShapes: [], shapes: [] },
      });
    }
  };

  const applyEvalData = (fen: string, moveIndex: number | null, data: any) => {
    if (currentFen.value === fen) {
      evalData.value = data;
      drawBestMoveArrow(showEvalDetails.value ? data?.best_move : undefined);
    }
    if (moveIndex !== null && moves.value[moveIndex]) {
      moves.value[moveIndex].evalData = data;
    }
  };

  const evaluatePosition = async (fen: string, moveIndex: number | null) => {
    if (!showEvalDetails.value) {
      drawBestMoveArrow(undefined);
      return;
    }

    if (isGameOver.value) {
      evalData.value = null;
      drawBestMoveArrow(undefined);
      return;
    }

    if (fenCache.has(fen)) {
      applyEvalData(fen, moveIndex, fenCache.get(fen));
      return;
    }

    evaluating.value = true;
    try {
      const res = await api.post('/api/evaluate-fen', { fen });
      fenCache.set(fen, res.data);
      applyEvalData(fen, moveIndex, res.data);
    } catch (err) {
      console.error('Lỗi đánh giá FEN:', err);
    } finally {
      evaluating.value = false;
    }
  };

  const toggleEvalDetails = () => {
    showEvalDetails.value = !showEvalDetails.value;
    if (!showEvalDetails.value) {
      drawBestMoveArrow(undefined);
    } else {
      evaluatePosition(currentFen.value, moves.value.length > 0 ? moves.value.length - 1 : null);
    }
  };

  const onBoardCreated = (apiInstance: any) => {
    boardApi.value = apiInstance;
    if (showEvalDetails.value) {
      evaluatePosition(START_FEN, null);
    } else {
      drawBestMoveArrow(undefined);
    }
  };

  const onBoardMove = async (moveInfo: any) => {
    if (isSyncingBoard) return;

    const newFen = boardApi.value?.getFen() || moveInfo?.after;
    const san = moveInfo?.san;
    if (!newFen || !san) return;

    const cached = fenCache.get(newFen) ?? null;

    moves.value.push({
      san,
      fen: newFen,
      evalData: cached,
    });
    currentFen.value = newFen;
    boardConfig.value.fen = newFen;
    drawBestMoveArrow(undefined);

    await nextTick();
    if (moveListRef.value) {
      moveListRef.value.scrollTop = moveListRef.value.scrollHeight;
    }

    if (showEvalDetails.value) {
      await evaluatePosition(newFen, moves.value.length - 1);
    }
  };

  const getLegalDests = (fen: string) => {
    const c = new Chess(fen);
    const dests = new Map<string, string[]>();
    c.board().forEach((row) => {
      row.forEach((sq) => {
        if (sq) {
          const ms = c.moves({ square: sq.square, verbose: true });
          if (ms.length) {
            dests.set(sq.square, ms.map((m) => m.to));
          }
        }
      });
    });
    return dests;
  };

  const undoMove = () => {
    if (moves.value.length === 0 || !boardApi.value) return;

    moves.value.pop();

    const lastRecord = moves.value[moves.value.length - 1];
    const targetFen = lastRecord ? lastRecord.fen : START_FEN;
    currentFen.value = targetFen;
    boardConfig.value.fen = targetFen;

    isSyncingBoard = true;
    boardApi.value.setPosition(targetFen);
    boardApi.value.setConfig({
      turnColor: chessState.value.turn() === 'w' ? 'white' : 'black',
      movable: {
        free: false,
        color: 'both',
        dests: getLegalDests(targetFen),
      },
    });
    isSyncingBoard = false;

    const cachedEval = lastRecord?.evalData ?? fenCache.get(targetFen);
    if (cachedEval) {
      if (lastRecord && !lastRecord.evalData) {
        lastRecord.evalData = cachedEval;
      }
      evalData.value = cachedEval;
      drawBestMoveArrow(showEvalDetails.value ? cachedEval.best_move : undefined);
    } else {
      drawBestMoveArrow(undefined);
      if (showEvalDetails.value) {
        evaluatePosition(targetFen, moves.value.length > 0 ? moves.value.length - 1 : null);
      }
    }
  };

  const resetBoard = () => {
    if (!boardApi.value) return;
    moves.value = [];
    currentFen.value = START_FEN;
    boardConfig.value.fen = START_FEN;

    isSyncingBoard = true;
    boardApi.value.setPosition(START_FEN);
    boardApi.value.setConfig({
      turnColor: 'white',
      movable: {
        free: false,
        color: 'both',
        dests: getLegalDests(START_FEN),
      },
    });
    isSyncingBoard = false;

    drawBestMoveArrow(undefined);
    if (showEvalDetails.value) {
      evaluatePosition(START_FEN, null);
    }
  };

  const flipBoard = () => {
    boardOrientation.value = boardOrientation.value === 'white' ? 'black' : 'white';
    boardApi.value?.toggleOrientation();
  };

  const whiteWinPercent = computed(() => {
    const c = chessState.value;
    if (c.isCheckmate()) return c.turn() === 'w' ? 0 : 100;
    if (c.isDraw()) return 50;

    if (!evalData.value) return 50;
    const mateVal = evalData.value.mate_in ?? evalData.value.mate;
    if (mateVal !== null && mateVal !== undefined) {
      return mateVal > 0 ? 100 : 0;
    }
    const cp = Number(evalData.value.eval_cp ?? 0);
    const pct = 50 + 50 * (2 / (1 + Math.exp(-0.00368208 * cp)) - 1);
    return Math.max(3, Math.min(97, pct));
  });

  const formattedEvalScore = computed(() => {
    const c = chessState.value;
    if (c.isCheckmate()) return c.turn() === 'w' ? '0-1' : '1-0';
    if (c.isDraw()) return '1/2-1/2';

    if (!evalData.value) return '0.0';
    const mateVal = evalData.value.mate_in ?? evalData.value.mate;
    if (mateVal !== null && mateVal !== undefined) {
      return `M${Math.abs(mateVal)}`;
    }
    const score = Number(evalData.value.eval_cp ?? 0) / 100;
    return score > 0 ? `+${score.toFixed(2)}` : score.toFixed(2);
  });

  const applyUciMove = (chessInstance: Chess, uci: string) => {
    const from = uci.slice(0, 2);
    const to = uci.slice(2, 4);
    const promo = uci.length > 4 ? uci[4] : undefined;
    return chessInstance.move(promo ? { from, to, promotion: promo } : { from, to });
  };

  const formattedBestMove = computed(() => {
    const uci = evalData.value?.best_move;
    if (!uci || uci.length < 4) return '—';
    try {
      const tempChess = new Chess(currentFen.value);
      const m = applyUciMove(tempChess, uci);
      return m ? m.san : uci;
    } catch {
      return uci;
    }
  });

  const formattedPv = computed(() => {
    const pvStr = evalData.value?.pv;
    if (!pvStr) return '';
    try {
      const tempChess = new Chess(currentFen.value);
      const tokens = pvStr.trim().split(/\s+/).slice(0, 8);
      const sanList: string[] = [];

      for (const uci of tokens) {
        if (uci.length < 4) break;
        const moveNum = tempChess.moveNumber();
        const isWhite = tempChess.turn() === 'w';
        const m = applyUciMove(tempChess, uci);
        if (!m) break;

        if (isWhite) {
          sanList.push(`${moveNum}. ${m.san}`);
        } else if (sanList.length === 0) {
          sanList.push(`${moveNum}... ${m.san}`);
        } else {
          sanList.push(m.san);
        }
      }
      return sanList.join(' ');
    } catch {
      return pvStr;
    }
  });

  const handleKeydown = (e: KeyboardEvent) => {
    if (e.key === 'ArrowLeft') {
      e.preventDefault();
      undoMove();
    }
  };

  const handleLogout = async () => {
    try {
      await api.post('/api/auth/logout');
    } finally {
      setAuthState(false);
      router.push({ name: 'login' });
    }
  };

  onMounted(async () => {
    window.addEventListener('keydown', handleKeydown);
    try {
      const meRes = await api.get('/api/auth/me');
      user.value = meRes.data.user;
    } catch (e) {
      console.error(e);
    }
  });

  onUnmounted(() => {
    window.removeEventListener('keydown', handleKeydown);
  });

  return {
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
    onBoardCreated,
    onBoardMove,
    undoMove,
    resetBoard,
    flipBoard,
    handleLogout,
    showEvalDetails,
    toggleEvalDetails,
  };
}