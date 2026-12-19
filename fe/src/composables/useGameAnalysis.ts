import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { Chess } from 'chess.js';
import { type BoardApi, type BoardConfig } from 'vue3-chessboard';
import {
  Chart as ChartJS,
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  Filler,
  Tooltip,
} from 'chart.js';
import api from '@/api/axios';
import { setAuthState } from '@/router';

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, Filler, Tooltip);

export interface ExploreMoveItem {
  ply: number;
  san: string;
  uci: string;
  fen: string;
  evalData: any | null;
}

export interface ExplorePairRow {
  moveNumber: number;
  white: { idx: number; san: string } | null;
  black: { idx: number; san: string } | null;
}

const ASSET_FILE_MAP: Record<string, string> = {
  brilliant: 'brilliant.png',
  critical: 'critical.png',
  best: 'best.png',
  good: 'good.png',
  okay: 'okay.png',
  book: 'book.png',
  forced: 'forced.png',
  tricky: 'tricky.png',
  inaccuracy: 'inaccuracy.png',
  mistake: 'mistake.png',
  blunder: 'blunder.png',
  missed_win: 'missed.png',
};

const BADGE_SYMBOL_MAP: Record<string, string> = {
  brilliant: '!!',
  critical: '!',
  best: '★',
  good: '👍',
  okay: '✓',
  book: '📖',
  forced: '→',
  tricky: '!?',
  inaccuracy: '?!',
  mistake: '?',
  blunder: '??',
  missed_win: '✕',
};

const HIGHLIGHT_LABELS = [
  'brilliant',
  'critical',
  'tricky',
  'inaccuracy',
  'mistake',
  'blunder',
  'missed_win',
];

const LABEL_COLOR_MAP: Record<string, string> = {
  brilliant: '#26c2a3',
  critical: '#6d9ac4',
  best: '#76b852',
  good: '#76b852',
  okay: '#95b878',
  book: '#c29b70',
  forced: '#76b852',
  tricky: '#7c6cf0',
  inaccuracy: '#f2c335',
  mistake: '#f5923d',
  blunder: '#eb4436',
  missed_win: '#f07167',
};

export function useGameAnalysis() {
  const route = useRoute();
  const router = useRouter();

  const user = ref<any>(null);
  const analysis = ref<any>(null);
  const currentPly = ref(0);
  const isPlaying = ref(false);
  const evalChartRef = ref<any>(null);
  const showEvalDetails = ref<boolean>(true);
  const boardOrientation = ref<'white' | 'black'>('white');

  // Explore Mode state
  const exploreBasePly = ref<number>(0);
  const exploreMoves = ref<ExploreMoveItem[]>([]);
  const exploreActiveIdx = ref<number>(-1);
  const exploreFen = ref<string>('');
  const isExploreMode = ref(false);
  const exploreEval = ref<any>(null);
  const evaluatingFen = ref(false);

  let playTimer: number | null = null;
  let pollTimer: number | null = null;
  let boardApi: BoardApi | null = null;
  const fenCache = new Map<string, any>();

  const boardConfig: BoardConfig = {
    coordinates: true,
    viewOnly: true,
  };

  const onBoardCreated = (apiInstance: BoardApi) => {
    boardApi = apiInstance;
  };

  const moveEvals = computed(() => analysis.value?.move_evals || []);
  const activeEval = computed(() =>
    currentPly.value > 0 ? moveEvals.value[currentPly.value - 1] : null
  );
  const upcomingEval = computed(() => moveEvals.value[currentPly.value] || null);

  const classificationIcon = (label?: string | null): string => {
    if (!label) return '';
    const file = ASSET_FILE_MAP[label];
    if (!file) return '';
    return new URL(`../assets/${file}`, import.meta.url).href;
  };

  const badgeSymbol = (label: string) => BADGE_SYMBOL_MAP[label] || '';

  const showInMoveList = (label?: string | null) => {
    return Boolean(label && !['best', 'good', 'okay', 'forced'].includes(label));
  };

  const countLabel = (side: 'w' | 'b', label: string) => {
    return moveEvals.value.filter(
      (m: any) => (side === 'w' ? m.ply % 2 === 1 : m.ply % 2 === 0) && m.label === label
    ).length;
  };

  const moveBadgeOverlay = computed(() => {
    if (isExploreMode.value || currentPly.value <= 0) return null;
    const ev = activeEval.value;
    if (!ev?.uci || ev.uci.length < 4 || !ev.label) return null;

    const icon = classificationIcon(ev.label);
    if (!icon) return null;

    const destSq = ev.uci.slice(2, 4);
    const fileIdx = destSq.charCodeAt(0) - 97;
    const rankIdx = parseInt(destSq[1], 10) - 1;

    const col = boardOrientation.value === 'white' ? fileIdx : 7 - fileIdx;
    const row = boardOrientation.value === 'white' ? 7 - rankIdx : rankIdx;

    return {
      label: ev.label,
      icon,
      symbol: badgeSymbol(ev.label),
      style: {
        left: `${(col + 1) * 12.5}%`,
        top: `${row * 12.5}%`,
      },
    };
  });

  const displayedEval = computed(() => {
    if (isExploreMode.value && exploreEval.value) {
      return exploreEval.value;
    }
    return activeEval.value;
  });

  const displayedUpcomingEval = computed(() => {
    if (isExploreMode.value) {
      return exploreEval.value;
    }
    return upcomingEval.value;
  });

  const formattedEvalScore = computed(() => {
    const ev = displayedEval.value;
    if (!ev) return '0.00';
    if (ev.mate_in !== null && ev.mate_in !== undefined) {
      if (ev.mate_in === 0) return '#';
      return ev.mate_in > 0 ? `+M${ev.mate_in}` : `-M${Math.abs(ev.mate_in)}`;
    }
    const score = (ev.eval_cp ?? 0) / 100;
    return score > 0 ? `+${score.toFixed(2)}` : score.toFixed(2);
  });

  const whiteWinPercent = computed(() => {
    const ev = displayedEval.value;
    if (!ev) return 50;
    if (ev.mate_in !== null && ev.mate_in !== undefined) {
      if (ev.mate_in === 0) {
        return ev.ply % 2 === 1 ? 100 : 0;
      }
      return ev.mate_in > 0 ? 100 : 0;
    }
    const cp = ev.eval_cp ?? 0;
    const winChance = 50 + 50 * (2 / (1 + Math.exp(-0.00368208 * cp)) - 1);
    return Math.max(2, Math.min(98, winChance));
  });

  const activePositionFen = computed(() => {
    if (isExploreMode.value && exploreFen.value) {
      return exploreFen.value;
    }
    const c = new Chess();
    for (let i = 0; i < currentPly.value; i++) {
      const m = moveEvals.value[i];
      if (m) c.move(m.san);
    }
    return c.fen();
  });

  const applyUciMove = (chessInstance: Chess, uci: string) => {
    const from = uci.slice(0, 2);
    const to = uci.slice(2, 4);
    const promo = uci.length > 4 ? uci[4] : undefined;
    return chessInstance.move(promo ? { from, to, promotion: promo } : { from, to });
  };

  const formattedBestMove = computed(() => {
    const uci = displayedUpcomingEval.value?.best_move;
    if (!uci || uci.length < 4) return '—';

    try {
      const tempChess = new Chess(activePositionFen.value);
      const move = applyUciMove(tempChess, uci);
      return move ? move.san : uci;
    } catch {
      return uci;
    }
  });

  const formattedPv = computed(() => {
    const pvStr = displayedUpcomingEval.value?.pv;
    if (!pvStr) return '';

    try {
      const tempChess = new Chess(activePositionFen.value);
      const uciTokens = pvStr.trim().split(/\s+/).slice(0, 8);
      const sanList: string[] = [];

      for (const uci of uciTokens) {
        if (uci.length < 4) break;
        const moveNum = tempChess.moveNumber();
        const isWhite = tempChess.turn() === 'w';
        const move = applyUciMove(tempChess, uci);
        if (!move) break;

        if (isWhite) {
          sanList.push(`${moveNum}. ${move.san}`);
        } else if (sanList.length === 0) {
          sanList.push(`${moveNum}... ${move.san}`);
        } else {
          sanList.push(move.san);
        }
      }
      return sanList.length > 0 ? sanList.join(' ') : pvStr;
    } catch {
      return pvStr;
    }
  });

  const updateBoardDraggable = (fen: string) => {
    const chess = new Chess(fen);
    const turnColor = chess.turn() === 'w' ? 'white' : 'black';

    const dests = new Map<any, any[]>();
    for (const m of chess.moves({ verbose: true })) {
      const list = dests.get(m.from) || [];
      list.push(m.to);
      dests.set(m.from, list);
    }

    boardApi?.setConfig({
      viewOnly: false,
      turnColor,
      movable: {
        free: false,
        color: turnColor,
        dests,
      },
    });
  };

  const isExploreBranchHere = (pair: any): boolean => {
    if (!isExploreMode.value || exploreMoves.value.length === 0) return false;
    return (
      exploreBasePly.value === pair.white?.ply ||
      exploreBasePly.value === pair.black?.ply
    );
  };

  const exploreMovePairs = computed<ExplorePairRow[]>(() => {
    const rows: ExplorePairRow[] = [];

    exploreMoves.value.forEach((m, idx) => {
      const moveNumber = Math.ceil(m.ply / 2);
      const isWhite = m.ply % 2 === 1;

      if (isWhite) {
        rows.push({
          moveNumber,
          white: { idx, san: m.san },
          black: null,
        });
      } else {
        const lastRow = rows[rows.length - 1];
        if (lastRow && lastRow.moveNumber === moveNumber && !lastRow.black) {
          lastRow.black = { idx, san: m.san };
        } else {
          rows.push({
            moveNumber,
            white: null,
            black: { idx, san: m.san },
          });
        }
      }
    });

    return rows;
  });

  const getMainlineFen = (ply: number): string => {
    const c = new Chess();
    for (let i = 0; i < ply; i++) {
      c.move(moveEvals.value[i].san);
    }
    return c.fen();
  };

  const applyEvalToExploreBoard = (fen: string, currentIdx: number, evalRes: any) => {
    if (exploreFen.value === fen) {
      const targetMove = exploreMoves.value[currentIdx];
      if (targetMove) {
        targetMove.evalData = evalRes;
      }
      exploreEval.value = evalRes;

      if (showEvalDetails.value && evalRes?.best_move && evalRes.best_move.length >= 4) {
        boardApi?.setConfig({
          drawable: {
            enabled: true,
            visible: true,
            shapes: [
              {
                orig: evalRes.best_move.slice(0, 2) as any,
                dest: evalRes.best_move.slice(2, 4) as any,
                brush: 'green',
              },
            ],
          },
        });
      } else {
        boardApi?.setConfig({
          drawable: {
            enabled: false,
            visible: false,
            shapes: [],
            autoShapes: [],
          },
        });
      }
    }
  };

  const onBoardMove = async (moveEvent: any) => {
    if (!moveEvent?.from || !moveEvent?.to) return;

    if (!isExploreMode.value) {
      isExploreMode.value = true;
      exploreBasePly.value = currentPly.value;
      exploreMoves.value = [];
      exploreActiveIdx.value = -1;
    } else if (exploreActiveIdx.value < exploreMoves.value.length - 1) {
      exploreMoves.value = exploreMoves.value.slice(0, exploreActiveIdx.value + 1);
    }

    const prevFen =
      (exploreActiveIdx.value >= 0
        ? exploreMoves.value[exploreActiveIdx.value]?.fen
        : undefined) ?? getMainlineFen(exploreBasePly.value);

    const tempChess = new Chess(prevFen);
    const moveObj = tempChess.move({
      from: moveEvent.from,
      to: moveEvent.to,
      promotion: moveEvent.promotion || 'q',
    });
    if (!moveObj) return;

    const newFen = tempChess.fen();
    const nextPly = exploreBasePly.value + exploreMoves.value.length + 1;
    const uci = `${moveEvent.from}${moveEvent.to}${moveEvent.promotion || ''}`;
    const cachedEval = fenCache.get(newFen) ?? null;

    const newItem: ExploreMoveItem = {
      ply: nextPly,
      san: moveObj.san,
      uci,
      fen: newFen,
      evalData: cachedEval,
    };
    exploreMoves.value.push(newItem);
    const currentIdx = exploreMoves.value.length - 1;
    exploreActiveIdx.value = currentIdx;
    exploreFen.value = newFen;

    updateBoardDraggable(newFen);

    if (!showEvalDetails.value) {
      boardApi?.setConfig({
        drawable: { enabled: false, visible: false, shapes: [], autoShapes: [] },
      });
      return;
    }

    if (cachedEval) {
      applyEvalToExploreBoard(newFen, currentIdx, cachedEval);
      return;
    }

    evaluatingFen.value = true;
    try {
      const res = await api.post('/api/evaluate-fen', { fen: newFen });
      fenCache.set(newFen, res.data);
      applyEvalToExploreBoard(newFen, currentIdx, res.data);
    } catch (err) {
      console.error('Lỗi evaluate-fen:', err);
    } finally {
      evaluatingFen.value = false;
    }
  };

  const goToExploreStep = (idx: number) => {
    const item = exploreMoves.value[idx];
    if (!item) return;

    isExploreMode.value = true;
    exploreActiveIdx.value = idx;
    exploreFen.value = item.fen;
    exploreEval.value = item.evalData;

    const lastMoveSquares = [item.uci.slice(0, 2), item.uci.slice(2, 4)];
    const bm = item.evalData?.best_move;
    const shapes =
      showEvalDetails.value && bm && bm.length >= 4
        ? [{ orig: bm.slice(0, 2) as any, dest: bm.slice(2, 4) as any, brush: 'green' }]
        : [];

    boardApi?.setPosition(item.fen);
    boardApi?.setConfig({
      lastMove: lastMoveSquares as any,
      drawable: {
        enabled: showEvalDetails.value,
        visible: showEvalDetails.value,
        shapes,
        autoShapes: [],
      },
    });
    updateBoardDraggable(item.fen);
  };

  const exitExploreMode = () => {
    isExploreMode.value = false;
    exploreMoves.value = [];
    exploreEval.value = null;
    goToPly(currentPly.value);
  };

  const movePairs = computed(() => {
    const pairs = [];
    for (let i = 0; i < moveEvals.value.length; i += 2) {
      pairs.push({
        moveNumber: Math.floor(i / 2) + 1,
        white: moveEvals.value[i],
        black: moveEvals.value[i + 1] || null,
      });
    }
    return pairs;
  });

  const currentMoveLabel = computed(() => {
    if (!activeEval.value) return 'Start';
    const num = Math.ceil(activeEval.value.ply / 2);
    const dots = activeEval.value.ply % 2 === 1 ? '.' : '...';
    return `${num}${dots} ${activeEval.value.san}`;
  });

  const goToPly = (ply: number) => {
    if (isExploreMode.value) {
      isExploreMode.value = false;
      exploreMoves.value = [];
      exploreEval.value = null;
    }

    const clamped = Math.max(0, Math.min(ply, moveEvals.value.length));
    currentPly.value = clamped;

    const chess = new Chess();
    for (let i = 0; i < clamped; i++) {
      chess.move(moveEvals.value[i].san);
    }

    const currentFen = chess.fen();
    const lastMoveUci = clamped > 0 ? moveEvals.value[clamped - 1]?.uci : null;
    const lastMoveSquares =
      lastMoveUci && lastMoveUci.length >= 4
        ? [lastMoveUci.slice(0, 2), lastMoveUci.slice(2, 4)]
        : undefined;

    const nextMoveEval = moveEvals.value[clamped];
    const arrowShapes =
      showEvalDetails.value && nextMoveEval?.best_move && nextMoveEval.best_move.length >= 4
        ? [
            {
              orig: nextMoveEval.best_move.slice(0, 2) as any,
              dest: nextMoveEval.best_move.slice(2, 4) as any,
              brush: 'green',
            },
          ]
        : [];

    boardApi?.setPosition(currentFen);
    boardApi?.setConfig({
      lastMove: lastMoveSquares as any,
      drawable: {
        enabled: showEvalDetails.value,
        visible: showEvalDetails.value,
        shapes: arrowShapes,
        autoShapes: [],
      },
    });

    updateBoardDraggable(currentFen);
    evalChartRef.value?.chart?.update('none');
  };

  const toggleEvalDetails = () => {
    showEvalDetails.value = !showEvalDetails.value;
    if (isExploreMode.value && exploreActiveIdx.value >= 0) {
      goToExploreStep(exploreActiveIdx.value);
    } else {
      goToPly(currentPly.value);
    }
  };

  const flipBoard = () => {
    boardApi?.toggleOrientation();
    boardOrientation.value = boardOrientation.value === 'white' ? 'black' : 'white';
  };

  const togglePlay = () => {
    if (isPlaying.value) {
      isPlaying.value = false;
      if (playTimer) clearInterval(playTimer);
    } else {
      isPlaying.value = true;
      playTimer = window.setInterval(() => {
        if (currentPly.value >= moveEvals.value.length) {
          togglePlay();
        } else {
          goToPly(currentPly.value + 1);
        }
      }, 900);
    }
  };

  const keyMoments = computed(() =>
    moveEvals.value
      .filter((m: any) => HIGHLIGHT_LABELS.includes(m.label))
      .map((m: any) => {
        const moveNum = Math.ceil(m.ply / 2);
        const dots = m.ply % 2 === 1 ? '.' : '...';
        return {
          ...m,
          displayMove: `${moveNum}${dots}${m.san}`,
        };
      })
  );

  const chartMaxBound = computed(() => {
    if (!moveEvals.value.length) return 10;

    let maxAbs = 0;
    for (const m of moveEvals.value) {
      if (m.mate_in !== null) {
        maxAbs = 10;
        break;
      }
      const val = Math.abs((m.eval_cp ?? 0) / 100);
      if (val > maxAbs) maxAbs = val;
    }

    if (maxAbs <= 0.4) return 0.5;
    if (maxAbs >= 10) return 10;
    return Math.ceil(maxAbs * 2) / 2;
  });

  const chartData = computed(() => {
    const bound = chartMaxBound.value;
    return {
      labels: moveEvals.value.map((m: any) => m.ply),
      datasets: [
        {
          data: moveEvals.value.map((m: any) => {
            if (m.mate_in !== null) {
              return m.mate_in > 0 || (m.mate_in === 0 && m.ply % 2 === 1) ? bound : -bound;
            }
            return Math.max(-bound, Math.min(bound, (m.eval_cp ?? 0) / 100));
          }),
          borderColor: '#BEE5BF',
          backgroundColor: 'rgba(190, 229, 191, 0.14)',
          borderWidth: 2,
          fill: true,
          tension: 0.25,
          pointRadius: moveEvals.value.map((m: any) =>
            HIGHLIGHT_LABELS.includes(m.label) ? 5 : 0
          ),
          pointHoverRadius: 7,
          pointBackgroundColor: moveEvals.value.map(
            (m: any) => LABEL_COLOR_MAP[m.label] || '#BEE5BF'
          ),
          pointBorderColor: '#111817',
          pointBorderWidth: 1.5,
        },
      ],
    };
  });

  const chartOptions = computed(() => {
    const bound = chartMaxBound.value;
    return {
      responsive: true,
      maintainAspectRatio: false,
      animation: false as const,
      interaction: {
        mode: 'index' as const,
        intersect: false,
      },
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: (ctx: any) => {
              const ev = moveEvals.value[ctx.dataIndex];
              if (!ev) return '';
              if (ev.mate_in !== null) {
                return `Eval: ${ev.mate_in > 0 ? `+M${ev.mate_in}` : `-M${Math.abs(ev.mate_in)}`}`;
              }
              const score = ((ev.eval_cp ?? 0) / 100).toFixed(2);
              return `Eval: ${Number(score) > 0 ? '+' + score : score}`;
            },
          },
        },
      },
      scales: {
        x: {
          grid: { color: 'rgba(52, 68, 64, 0.25)' },
          ticks: { color: '#7b8a86', font: { size: 10 } },
        },
        y: {
          min: -bound,
          max: bound,
          grid: { color: 'rgba(52, 68, 64, 0.25)' },
          ticks: {
            color: '#7b8a86',
            font: { size: 10 },
            stepSize: bound / 2,
          },
        },
      },
      onClick: (_e: any, elements: any[]) => {
        if (elements.length > 0) {
          goToPly(elements[0].index + 1);
        }
      },
    };
  });

  const currentPlyLinePlugin = {
    id: 'currentPlyLine',
    afterDatasetsDraw(chart: any) {
      const ply = currentPly.value;
      if (ply <= 0) return;

      const index = ply - 1;
      const meta = chart.getDatasetMeta(0);
      const point = meta?.data?.[index];
      if (!point) return;

      const { ctx, chartArea } = chart;
      const x = point.x;
      const y = point.y;

      ctx.save();
      ctx.beginPath();
      ctx.moveTo(x, chartArea.top);
      ctx.lineTo(x, chartArea.bottom);
      ctx.lineWidth = 2;
      ctx.strokeStyle = 'rgba(245, 247, 246, 0.75)';
      ctx.stroke();

      ctx.beginPath();
      ctx.arc(x, y, 4.5, 0, Math.PI * 2);
      ctx.fillStyle = '#F5F7F6';
      ctx.fill();
      ctx.lineWidth = 2;
      ctx.strokeStyle = '#111817';
      ctx.stroke();
      ctx.restore();
    },
  };

  watch(currentPly, () => {
    evalChartRef.value?.chart?.update('none');
  });

  const stopPolling = () => {
    if (pollTimer !== null) {
      clearInterval(pollTimer);
      pollTimer = null;
    }
  };

  const fetchAnalysis = async (id: string) => {
    stopPolling();
    const res = await api.get(`/api/analyses/${id}`);
    analysis.value = res.data;

    if (['queued', 'running'].includes(res.data.status)) {
      startPolling(id);
    } else {
      goToPly(0);
    }
  };

  const startPolling = (id: string) => {
    stopPolling();
    pollTimer = window.setInterval(async () => {
      try {
        const res = await api.get(`/api/analyses/${id}`);
        analysis.value = res.data;

        if (res.data.status === 'done' || res.data.status === 'failed') {
          stopPolling();
          goToPly(0);
        }
      } catch (err) {
        console.error('Lỗi cập nhật tiến độ phân tích:', err);
      }
    }, 2500);
  };

  const handleKeydown = (e: KeyboardEvent) => {
    if (e.key === 'ArrowLeft') goToPly(currentPly.value - 1);
    if (e.key === 'ArrowRight') goToPly(currentPly.value + 1);
  };

  const handleLogout = async () => {
    stopPolling();
    try {
      await api.post('/api/auth/logout');
    } finally {
      setAuthState(false);
      router.push('/login');
    }
  };

  onMounted(async () => {
    window.addEventListener('keydown', handleKeydown);
    const meRes = await api.get('/api/auth/me');
    user.value = meRes.data.user;
    await fetchAnalysis(String(route.params.id));
  });

  onUnmounted(() => {
    window.removeEventListener('keydown', handleKeydown);
    stopPolling();
    if (playTimer) clearInterval(playTimer);
  });

  return {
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
    keyMoments,
    chartData,
    chartOptions,
    currentPlyLinePlugin,
    onBoardCreated,
    onBoardMove,
    isExploreBranchHere,
    goToExploreStep,
    exitExploreMode,
    classificationIcon,
    badgeSymbol,
    showInMoveList,
    countLabel,
    goToPly,
    flipBoard,
    togglePlay,
    handleLogout,
    showEvalDetails,
    toggleEvalDetails,
    boardOrientation,
  };
}