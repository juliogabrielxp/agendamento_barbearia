import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { ChevronLeft, Mail } from 'lucide-react';
import api from '../lib/api';
import ImagemComFallback from '../components/ImagemComFallback';
import { lerPendente } from '../lib/agendamentoPendente';

const ESPERA_PARA_REENVIAR = 60;

const INPUT_CLASSE = 'campo';

export default function Login() {
    const [estabelecimento, setEstabelecimento] = useState(null);
    const [modo, setModo] = useState('entrar');
    const [form, setForm] = useState({ nome: '', email: '', email_confirmation: '', password: '', password_confirmation: '' });
    const [erros, setErros] = useState(() =>
        new URLSearchParams(window.location.search).get('erro') === 'google-email-em-uso'
            ? { geral: ['Já existe uma conta com este e-mail. Entre com e-mail e senha.'] }
            : {}
    );
    // Primeiro só os dois botões; o formulário abre ao escolher e-mail (ou já aberto, se há erro a mostrar nele)
    const [comEmail, setComEmail] = useState(() => Boolean(erros.geral));
    const [enviando, setEnviando] = useState(false);
    const [codigo, setCodigo] = useState('');
    const [emailPendente, setEmailPendente] = useState('');
    const [aviso, setAviso] = useState('');
    const [segundosParaReenviar, setSegundosParaReenviar] = useState(0);

    const criando = modo === 'criar';
    const confirmando = modo === 'confirmar';
    const erro = campo => erros[campo]?.[0];
    const temHorarioGuardado = lerPendente() !== null;

    useEffect(() => {
        api.get('/api/me')
            .then(({ data }) => window.location.replace(data.estabelecimento ? '/app/painel' : '/app'))
            .catch(() => {});

        api.get('/api/estabelecimento')
            .then(({ data }) => setEstabelecimento(data))
            .catch(() => {});
    }, []);

    useEffect(() => {
        if (segundosParaReenviar <= 0) return;
        const id = setTimeout(() => setSegundosParaReenviar(s => s - 1), 1000);
        return () => clearTimeout(id);
    }, [segundosParaReenviar]);

    function handleChange(campo, valor) {
        setForm(prev => ({ ...prev, [campo]: valor }));
    }

    function alternarModo() {
        setModo(criando ? 'entrar' : 'criar');
        setErros({});
    }

    function voltarParaOpcoes() {
        setComEmail(false);
        setModo('entrar');
        setErros({});
    }

    function mostrarErro(error) {
        const status = error.response?.status;
        const dados = error.response?.data;

        if ([422, 429, 503].includes(status) && dados?.errors) {
            setErros(dados.errors);
        } else if (status === 429) {
            setErros({ geral: ['Muitas tentativas. Aguarde um minuto.'] });
        } else {
            setErros({ geral: ['Não foi possível continuar. Tente novamente.'] });
        }
    }

    function voltarParaCadastro() {
        setModo('criar');
        setCodigo('');
        setAviso('');
        setErros({});
    }

    async function handleConfirmar(e) {
        e.preventDefault();
        setEnviando(true);
        setErros({});
        setAviso('');

        try {
            await api.post('/cadastro-cliente/confirmar', { codigo });

            // A vitrine retoma o horário guardado, se houver
            window.location.href = '/app';
        } catch (error) {
            mostrarErro(error);
        } finally {
            setEnviando(false);
        }
    }

    async function handleReenviar() {
        setErros({});
        setAviso('');

        try {
            await api.post('/cadastro-cliente/reenviar-codigo');
            setCodigo('');
            setAviso('Enviamos um novo código.');
            setSegundosParaReenviar(ESPERA_PARA_REENVIAR);
        } catch (error) {
            mostrarErro(error);
        }
    }

    async function handleSubmit(e) {
        e.preventDefault();
        setEnviando(true);
        setErros({});

        try {
            await api.get('/sanctum/csrf-cookie');

            if (criando) {
                if (form.email.trim() !== form.email_confirmation.trim()) {
                    setErros({ email_confirmation: ['Os e-mails não são iguais.'] });
                    return;
                }

                // A conta só é criada depois que o código enviado por e-mail for confirmado
                const { data } = await api.post('/cadastro-cliente', form);
                setEmailPendente(data.email);
                setCodigo('');
                setAviso('');
                setSegundosParaReenviar(ESPERA_PARA_REENVIAR);
                setModo('confirmar');
                return;
            }

            await api.post('/login-cliente', { email: form.email, password: form.password });

            // A vitrine retoma o horário guardado, se houver
            window.location.href = '/app';
        } catch (error) {
            mostrarErro(error);
        } finally {
            setEnviando(false);
        }
    }

    return (
        <div className="min-h-dvh px-6 pt-3 pb-[calc(2rem+env(safe-area-inset-bottom))]">
            <div className="max-w-sm mx-auto w-full">
                {comEmail && !confirmando ? (
                    <button type="button" onClick={voltarParaOpcoes} className="btn-texto -ml-1.5 gap-0.5">
                        <ChevronLeft size={20} />
                        Voltar
                    </button>
                ) : (
                    <Link to="/app" className="btn-texto -ml-1.5 gap-0.5">
                        <ChevronLeft size={20} />
                        Voltar
                    </Link>
                )}

                <div className="flex flex-col items-center text-center mt-6 mb-8">
                    {estabelecimento?.imagem_url && (
                        <ImagemComFallback src={estabelecimento.imagem_url} nome={estabelecimento.nome} tamanho={72} />
                    )}
                    <h1 className="titulo-grande mt-4">
                        {confirmando ? 'Confirmar e-mail' : criando ? 'Criar conta' : 'Entrar'}
                    </h1>
                    {confirmando && (
                        <p className="text-base text-texto-2 mt-2">
                            Código enviado para <span className="font-semibold text-texto break-all">{emailPendente}</span>
                        </p>
                    )}
                </div>

                {confirmando ? (
                    <ConfirmarCodigo
                        codigo={codigo}
                        onChangeCodigo={setCodigo}
                        onSubmit={handleConfirmar}
                        onReenviar={handleReenviar}
                        onTrocarEmail={voltarParaCadastro}
                        enviando={enviando}
                        segundosParaReenviar={segundosParaReenviar}
                        aviso={aviso}
                        erro={erro('codigo') ?? erro('email') ?? erro('geral')}
                    />
                ) : !comEmail ? (
                    <>
                        <div className="space-y-3">
                            <button
                                type="button"
                                onClick={() => { window.location.href = '/auth/google/cliente/redirect'; }}
                                className="btn btn-superficie w-full min-h-[3.125rem] gap-3"
                            >
                                <GoogleIcon />
                                Entrar com Google
                            </button>
                            <button
                                type="button"
                                onClick={() => setComEmail(true)}
                                className="btn btn-superficie w-full min-h-[3.125rem] gap-3"
                            >
                                <Mail size={20} aria-hidden="true" />
                                Entrar com e-mail
                            </button>
                        </div>

                        {/* Quem está no meio de um agendamento é cliente: não precisa ver esta saída */}
                        {!temHorarioGuardado && (
                            <Link to="/app/painel/entrar" className="btn-texto w-full mt-6 text-sm">Sou profissional</Link>
                        )}
                    </>
                ) : (
                    <>
                    <form onSubmit={handleSubmit} className="space-y-3">
                        {criando && (
                            <div>
                                <input
                                    type="text"
                                    placeholder="Seu nome"
                                    aria-label="Seu nome"
                                    value={form.nome}
                                    onChange={e => handleChange('nome', e.target.value)}
                                    required
                                    autoComplete="name"
                                    className={INPUT_CLASSE}
                                />
                                {erro('nome') && <p role="alert" className="nota-erro mt-1">{erro('nome')}</p>}
                            </div>
                        )}

                        <div>
                            <input
                                type="email"
                                placeholder="E-mail"
                                aria-label="E-mail"
                                autoFocus
                                value={form.email}
                                onChange={e => handleChange('email', e.target.value)}
                                required
                                autoComplete="email"
                                className={INPUT_CLASSE}
                            />
                            {erro('email') && <p role="alert" className="nota-erro mt-1">{erro('email')}</p>}
                        </div>

                        {criando && (
                            <div>
                                <input
                                    type="email"
                                    placeholder="Confirme o e-mail"
                                    aria-label="Confirme o e-mail"
                                    value={form.email_confirmation}
                                    onChange={e => handleChange('email_confirmation', e.target.value)}
                                    // Obriga a digitar de novo, senão um e-mail errado colado passaria igual
                                    onPaste={e => e.preventDefault()}
                                    required
                                    autoComplete="off"
                                    className={INPUT_CLASSE}
                                />
                                {erro('email_confirmation') && (
                                    <p role="alert" className="nota-erro mt-1">{erro('email_confirmation')}</p>
                                )}
                            </div>
                        )}

                        <div>
                            <input
                                type="password"
                                placeholder="Senha"
                                    aria-label="Senha"
                                value={form.password}
                                onChange={e => handleChange('password', e.target.value)}
                                required
                                autoComplete={criando ? 'new-password' : 'current-password'}
                                className={INPUT_CLASSE}
                            />
                            {erro('password') && <p role="alert" className="nota-erro mt-1">{erro('password')}</p>}
                        </div>

                        {criando && (
                            <input
                                type="password"
                                placeholder="Confirme a senha"
                                aria-label="Confirme a senha"
                                value={form.password_confirmation}
                                onChange={e => handleChange('password_confirmation', e.target.value)}
                                required
                                autoComplete="new-password"
                                className={INPUT_CLASSE}
                            />
                        )}

                        {erro('geral') && <p role="alert" className="nota-erro">{erro('geral')}</p>}

                        <button
                            type="submit"
                            disabled={enviando}
                            className="btn btn-primario w-full min-h-[3.125rem]"
                        >
                            {enviando ? 'Aguarde…' : criando ? 'Criar conta' : 'Entrar'}
                        </button>
                    </form>

                    <button
                        onClick={alternarModo}
                        className="btn-texto w-full mt-3"
                    >
                        {criando ? 'Já tenho conta' : 'Criar conta'}
                    </button>
                    </>
                )}
            </div>
        </div>
    );
}

function ConfirmarCodigo({ codigo, onChangeCodigo, onSubmit, onReenviar, onTrocarEmail, enviando, segundosParaReenviar, aviso, erro }) {
    return (
        <>
            <form onSubmit={onSubmit} className="space-y-3">
                <div>
                    <input
                        type="text"
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        pattern="[0-9]{6}"
                        maxLength={6}
                        placeholder="000000"
                        aria-label="Código de confirmação"
                        value={codigo}
                        onChange={e => onChangeCodigo(e.target.value.replace(/\D/g, '').slice(0, 6))}
                        required
                        autoFocus
                        className={`${INPUT_CLASSE} min-h-14 text-center text-2xl font-semibold tracking-[0.4em] tabular-nums`}
                    />
                    {erro && <p role="alert" className="nota-erro mt-1.5">{erro}</p>}
                    {aviso && !erro && <p role="status" className="text-sm font-medium text-sucesso mt-1.5">{aviso}</p>}
                </div>

                <button
                    type="submit"
                    disabled={enviando || codigo.length !== 6}
                    className="btn btn-primario w-full min-h-[3.125rem]"
                >
                    {enviando ? 'Aguarde…' : 'Confirmar'}
                </button>
            </form>

            <p className="text-sm text-texto-2 text-center mt-4">
                Confira também o spam.
            </p>

            <div className="flex justify-between gap-3 mt-1">
                <button
                    onClick={onTrocarEmail}
                    className="btn-texto"
                >
                    Trocar e-mail
                </button>
                <button
                    onClick={onReenviar}
                    disabled={segundosParaReenviar > 0}
                    className="btn-texto tabular-nums"
                >
                    {segundosParaReenviar > 0 ? `Reenviar em ${segundosParaReenviar}s` : 'Reenviar código'}
                </button>
            </div>
        </>
    );
}

function GoogleIcon() {
    return (
        <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true">
            <path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3c-1.6 4.6-6 8-11.3 8-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.9 1.2 8 3.1l6-6C34.6 5.1 29.6 3 24 3 12.4 3 3 12.4 3 24s9.4 21 21 21 21-9.4 21-21c0-1.4-.1-2.7-.4-3.5z"/>
            <path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.6 15.9 18.9 13 24 13c3.1 0 5.9 1.2 8 3.1l6-6C34.6 6.1 29.6 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/>
            <path fill="#4CAF50" d="M24 44c5.5 0 10.4-1.9 14.3-5.1l-6.6-5.4C29.6 35.5 27 36.5 24 36.5c-5.2 0-9.6-3.3-11.3-8l-6.6 5.1C9.6 39.6 16.3 44 24 44z"/>
            <path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.3-2.2 4.2-4.1 5.6l6.6 5.4C41.5 35.9 44 30.5 44 24c0-1.4-.1-2.7-.4-3.5z"/>
        </svg>
    );
}
