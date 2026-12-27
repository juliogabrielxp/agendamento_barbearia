import { useEffect, useId, useState } from 'react';
import api from '../lib/api';
import { dataLocal } from '../lib/formatar';

// Muda só o dia e a hora: serviço, profissional, duração e preço continuam os da reserva
export default function RemarcarAgendamento({ agendamento, onRemarcado, onFechar }) {
    const hoje = dataLocal();
    const diaAtual = dataLocal(new Date(agendamento.inicio));
    const [data, setData] = useState(diaAtual < hoje ? hoje : diaAtual);
    const [horario, setHorario] = useState('');
    // null = consultando
    const [horarios, setHorarios] = useState(null);
    const [recarga, setRecarga] = useState(0);
    const [salvando, setSalvando] = useState(false);
    const [erro, setErro] = useState(null);
    // O mesmo agendamento pode aparecer nos pedidos e na agenda do dia
    const id = useId();

    useEffect(() => {
        setHorario('');
        setHorarios(null);
        if (!data) return;

        // Resposta atrasada de um dia anterior não pode sobrescrever a atual
        let atual = true;
        api.get(`/api/agenda/${agendamento.id}/horarios`, { params: { data } })
            .then(response => atual && setHorarios(response.data))
            .catch(() => atual && setErro('Não foi possível carregar os horários. Tente novamente.'));
        return () => { atual = false; };
    }, [agendamento.id, data, recarga]);

    async function handleSubmit(event) {
        event.preventDefault();
        setErro(null);
        setSalvando(true);
        try {
            await api.patch(`/api/agenda/${agendamento.id}/horario`, { inicio: `${data} ${horario}` });
            onRemarcado({ data, horario });
        } catch (error) {
            setErro(error.response?.data?.message ?? 'Não foi possível remarcar. Tente novamente.');
            // Alguém ocupou o horário nesse meio-tempo: mostra os que sobraram
            if (error.response?.status === 409) setRecarga(n => n + 1);
            setSalvando(false);
        }
    }

    return (
        <form onSubmit={handleSubmit} className="mt-4 pt-4 border-t border-separador space-y-3">
            <div>
                <label htmlFor={`${id}-data`} className="rotulo">Novo dia</label>
                <input id={`${id}-data`} type="date" required min={hoje} value={data}
                    onChange={e => { setErro(null); setData(e.target.value); }} className="campo" />
            </div>
            <div>
                <label htmlFor={`${id}-horario`} className="rotulo">Novo horário</label>
                <select id={`${id}-horario`} required disabled={!horarios?.length} value={horario} onChange={e => setHorario(e.target.value)} className="campo">
                    <option value="">
                        {!data ? 'Escolha o dia' : horarios === null ? 'Carregando…' : horarios.length === 0 ? 'Nenhum horário livre nesse dia' : 'Escolha…'}
                    </option>
                    {horarios?.map(h => <option key={h} value={h}>{h}</option>)}
                </select>
            </div>

            <p className="text-sm text-texto-2">O cliente só recebe aviso se ativou as notificações no app. Combine com ele antes.</p>
            {erro && <p role="alert" className="nota-erro">{erro}</p>}

            <div className="flex gap-2">
                <button type="submit" disabled={salvando || !horario} className="btn btn-primario flex-1 px-2">
                    {salvando ? 'Salvando…' : 'Salvar'}
                </button>
                <button type="button" onClick={onFechar} disabled={salvando} className="btn btn-secundario flex-1 px-2">Voltar</button>
            </div>
        </form>
    );
}
