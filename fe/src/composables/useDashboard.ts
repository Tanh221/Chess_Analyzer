import { ref, watch, computed, onMounted } from 'vue';
import { useRouter } from 'vue-router';
import { Chess } from 'chess.js';
import api from '@/api/axios';
import { setAuthState } from '@/router';

export function useDashboard() {
  const router = useRouter();
  const user = ref<any>(null);
  const games = ref<any[]>([]);
  const loadingDashboard = ref(true);
  const rawPgn = ref('');
  const selectedGameIndex = ref(0);
  const isDragging = ref(false);
  const submitting = ref(false);
  const errorMsg = ref('');
  const searchQuery = ref('');
  const statusFilter = ref('all');
  const fileInput = ref<HTMLInputElement | null>(null);
  const extPlatform = ref<'chesscom' | 'lichess'>('chesscom');
  const extUsername = ref('');
  const fetchingExt = ref(false);
  const extGames = ref<any[]>([]);
  const currentPage = ref<number>(1);
  const pageSize = 5;

  const fetchExternalGames = async () => {
    if (!extUsername.value.trim()) return;
    fetchingExt.value = true;
    errorMsg.value = '';
    extGames.value = [];
    try {
      const res = await api.get('/api/external-games', {
        params: {
          platform: extPlatform.value,
          username: extUsername.value.trim(),
        },
      });
      extGames.value = res.data.games || [];
      if (extGames.value.length === 0) {
        errorMsg.value = 'Tài khoản này chưa có ván đấu nào gần đây.';
      } else {
        rawPgn.value = extGames.value[0].pgn;
        selectedGameIndex.value = 0;
      }
    } catch (err: any) {
      errorMsg.value = err.response?.data?.message || 'Không thể lấy dữ liệu từ nền tảng.';
    } finally {
      fetchingExt.value = false;
    }
  };

  const selectExternalGame = (pgn: string) => {
    rawPgn.value = pgn;
    selectedGameIndex.value = 0;
  };

  const isValidPgn = (pgnText: string): boolean => {
    const trimmed = pgnText.trim();
    if (!trimmed) return false;
    try {
      const chess = new Chess();
      chess.loadPgn(trimmed, { strict: false });
      return chess.history().length > 0;
    } catch {
      return false;
    }
  };

  const parsedGames = computed(() => {
    const text = rawPgn.value.trim();
    if (!text) return [];
    const chunks = text.split(/(?=\[Event\s+")/).map((s) => s.trim()).filter(Boolean);

    return chunks
      .filter((pgn) => isValidPgn(pgn))
      .map((pgn) => {
        const w = pgn.match(/\[White\s+"([^"]+)"\]/)?.[1] || 'White';
        const b = pgn.match(/\[Black\s+"([^"]+)"\]/)?.[1] || 'Black';
        const r = pgn.match(/\[Result\s+"([^"]+)"\]/)?.[1] || '*';
        return { pgn, title: `${w} vs ${b} (${r})` };
      });
  });

  watch(rawPgn, (val) => {
    errorMsg.value = '';
    selectedGameIndex.value = 0;
    if (!val.trim()) return;

    if (parsedGames.value.length === 0) {
      errorMsg.value = 'Định dạng PGN không hợp lệ hoặc không chứa nước đi cờ vua đúng luật (vd: 1. e4 e5 2. Nf3 Nc6).';
    }
  });

  const latestAnalysis = (game: any) => game.analyses?.[0] || null;

  const formatStatus = (analysis: any) => {
    if (!analysis) return 'Not analyzed';
    if (analysis.status === 'running') return `Running ${analysis.progress}%`;
    return analysis.status.charAt(0).toUpperCase() + analysis.status.slice(1);
  };

  const avgAccuracy = computed(() => {
    const done = games.value.map(latestAnalysis).filter((a) => a?.status === 'done' && a.white_accuracy);
    if (!done.length) return '0.0';
    const sum = done.reduce((acc, a) => acc + a.white_accuracy, 0);
    return (sum / done.length).toFixed(1);
  });

  const filteredGames = computed(() => {
    return games.value.filter((g) => {
      const q = searchQuery.value.toLowerCase();
      const matchName = g.white.toLowerCase().includes(q) || g.black.toLowerCase().includes(q);
      const st = latestAnalysis(g)?.status || 'none';
      const matchStatus = statusFilter.value === 'all' || st === statusFilter.value;
      return matchName && matchStatus;
    });
  });

  const totalPages = computed(() =>
    Math.max(1, Math.ceil(filteredGames.value.length / pageSize))
  );

  const visiblePages = computed<(number | '...')[]>(() => {
    const total = totalPages.value;
    const current = currentPage.value;

    if (total <= 5) {
      return Array.from({ length: total }, (_, i) => i + 1);
    }

    let start = Math.max(1, current - 2);
    let end = Math.min(total, current + 2);

    if (current <= 3) {
      start = 1;
      end = 5;
    } else if (current >= total - 2) {
      start = total - 4;
      end = total;
    }

    const items: (number | '...')[] = [];
    if (start > 1) items.push('...');
    for (let i = start; i <= end; i++) {
      items.push(i);
    }
    if (end < total) items.push('...');

    return items;
  });

  const paginatedGames = computed(() => {
    const start = (currentPage.value - 1) * pageSize;
    return filteredGames.value.slice(start, start + pageSize);
  });

  watch([searchQuery, statusFilter], () => {
    currentPage.value = 1;
  });

  watch(totalPages, (newTotal) => {
    if (currentPage.value > newTotal) {
      currentPage.value = newTotal;
    }
  });

  const readPgnFile = (file: File) => {
    const reader = new FileReader();
    reader.onload = () => {
      rawPgn.value = String(reader.result || '');
      selectedGameIndex.value = 0;
    };
    reader.readAsText(file);
  };

  const handleFileSelect = (e: Event) => {
    const file = (e.target as HTMLInputElement).files?.[0];
    if (file) readPgnFile(file);
  };

  const handleFileDrop = (e: DragEvent) => {
    isDragging.value = false;
    const file = e.dataTransfer?.files?.[0];
    if (file) readPgnFile(file);
  };

  const saveAndAnalyze = async () => {
    const target = parsedGames.value[selectedGameIndex.value];
    if (!target || !isValidPgn(target.pgn)) {
      errorMsg.value = 'Vui lòng nhập PGN hợp lệ trước khi phân tích.';
      return;
    }

    submitting.value = true;
    errorMsg.value = '';
    try {
      const gameRes = await api.post('/api/games', { pgn: target.pgn });
      const analysisRes = await api.post(`/api/games/${gameRes.data.id}/analyses`);
      router.push(`/analyses/${analysisRes.data.id}`);
    } catch (err: any) {
      errorMsg.value = err.response?.data?.message || 'Lỗi khi lưu PGN. Vui lòng kiểm tra lại định dạng.';
    } finally {
      submitting.value = false;
    }
  };

  const deleteGame = async (id: number) => {
    if (!confirm('Xóa ván cờ này?')) return;
    await api.delete(`/api/games/${id}`);
    games.value = games.value.filter((g) => g.id !== id);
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
    loadingDashboard.value = true;
    try {
      const [meRes, gamesRes] = await Promise.allSettled([
        api.get('/api/auth/me'),
        api.get('/api/games'),
      ]);

      if (meRes.status === 'fulfilled') {
        user.value = meRes.value.data.user;
      } else {
        console.error('Lỗi lấy thông tin user:', meRes.reason);
      }

      if (gamesRes.status === 'fulfilled') {
        games.value = gamesRes.value.data.data || [];
      } else {
        console.error('Lỗi lấy danh sách ván cờ:', gamesRes.reason);
      }
    } finally {
      loadingDashboard.value = false;
    }
  });

  return {
    router,
    user,
    games,
    loadingDashboard,
    rawPgn,
    selectedGameIndex,
    isDragging,
    submitting,
    errorMsg,
    searchQuery,
    statusFilter,
    fileInput,
    extPlatform,
    extUsername,
    fetchingExt,
    extGames,
    currentPage,
    pageSize,
    parsedGames,
    avgAccuracy,
    filteredGames,
    totalPages,
    visiblePages,
    paginatedGames,
    fetchExternalGames,
    selectExternalGame,
    latestAnalysis,
    formatStatus,
    handleFileSelect,
    handleFileDrop,
    saveAndAnalyze,
    deleteGame,
    handleLogout,
  };
}