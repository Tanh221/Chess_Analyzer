import { ref } from 'vue';
import { useRouter } from 'vue-router';
import api from '@/api/axios';
import { setAuthState } from '@/router';

export function useAuthForm() {
  const router = useRouter();
  const mode = ref<'login' | 'register'>('login');
  const name = ref('');
  const email = ref('');
  const password = ref('');
  const showPassword = ref(false);
  const rememberMe = ref(true);
  const agreeTerms = ref(false);
  const loading = ref(false);
  const errorMsg = ref('');

  const switchMode = (newMode: 'login' | 'register') => {
    mode.value = newMode;
    errorMsg.value = '';
  };

  const handleSubmit = async () => {
    loading.value = true;
    errorMsg.value = '';

    try {
      const endpoint = mode.value === 'login' ? '/api/auth/login' : '/api/auth/register';
      const payload =
        mode.value === 'login'
          ? {
              email: email.value,
              password: password.value,
              remember: rememberMe.value,
            }
          : {
              name: name.value,
              email: email.value,
              password: password.value,
            };

      const res = await api.post(endpoint, payload);

      if (res.data?.token) {
        localStorage.setItem('auth_token', res.data.token);
      }

      setAuthState(true);
      router.push('/');
    } catch (err: any) {
      const errors = err.response?.data?.errors;
      if (errors) {
        errorMsg.value = Object.values(errors).flat().join(' ');
      } else {
        errorMsg.value = err.response?.data?.message || 'Đăng nhập thất bại. Vui lòng thử lại.';
      }
    } finally {
      loading.value = false;
    }
  };

  // Dữ liệu thế cờ trang trí 8x8 bên cột trái
  const previewSquares = [
    'r', '', 'b', 'q', '', 'r', 'k', '',
    'p', 'p', '', 'n', 'b', '', 'p', '',
    '', '', 'p', 'p', '', 'n', '', '',
    '', '', '', '', 'p', '', '', '',
    '', '', 'B', 'P', 'P', '', '', '',
    '', '', 'N', '', '', '', '', '',
    'P', 'P', '', '', '', 'P', 'P', 'P',
    'R', '', '', 'Q', 'R', '', 'K', '',
  ];

  const isLightSquare = (idx: number) => {
    const row = Math.floor(idx / 8);
    const col = idx % 8;
    return (row + col) % 2 === 0;
  };

  const pieceSymbol = (p: string) => {
    const map: Record<string, string> = {
      k: '♚', q: '♛', r: '♜', b: '♝', n: '♞', p: '♟',
      K: '♔', Q: '♕', R: '♖', B: '♗', N: '♘', P: '♙',
    };
    return map[p] || '';
  };

  return {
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
  };
}