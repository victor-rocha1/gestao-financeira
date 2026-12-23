<?php
declare(strict_types=1);

namespace App\Copia;

use App\Apoio\Formatador;
use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use JsonException;

/**
 * A cópia de segurança (HU-37 e HT-08): todas as tabelas dos dois perfis num arquivo só,
 * compactado e criptografado (AES-256-GCM, que também acusa arquivo mexido). Feita em PHP porque
 * a hospedagem não garante o mysqldump.
 *
 * A chave fica em COPIA_CHAVE, no .env, e no gerenciador de senhas do dono: sem ela, ninguém
 * abre a cópia. Os arquivos ficam numa pasta fora do webroot e do repositório.
 */
class CopiaDeSeguranca
{
    /**
     * Quem pediu a cópia, no nome do arquivo: o agendador, o botão de baixar, a que se guarda
     * antes de restaurar e a que o dono enviou para restaurar.
     */
    public const TIPOS = ['diaria', 'baixada', 'antes', 'enviada'];

    /**
     * Tabelas de controle do CakePHP: a lista de migrations vai à parte, para conferir a versão.
     */
    private const CONTROLE = ['cake_migrations', 'cake_seeds'];

    /**
     * Quantas diárias ficam em cada período: dias, semanas (de segunda a domingo) e meses.
     */
    private const RETENCAO = ['Y-m-d' => 7, 'o-W' => 4, 'Y-m' => 12];
    private const DIAS_DAS_OUTRAS = 30;
    private const HORAS_SEM_COPIA = 36;
    private const FALHA = 'falha.txt';

    private const MARCA = "COPIAFIN1\n";
    private const CIFRA = 'aes-256-gcm';
    private const TAMANHO_DO_IV = 12;
    private const TAMANHO_DO_SELO = 16;
    private const NOME = '/^copia-(\d{4}-\d{2}-\d{2}-\d{6})-([a-z]+)\.copia$/';

    /**
     * Se há uma chave de 32 bytes em hexadecimal.
     */
    public function configurada(): bool
    {
        return preg_match('/^[0-9a-f]{64}$/i', (string)Configure::read('Copia.chave')) === 1;
    }

    /**
     * Copia o banco como está agora e guarda na pasta.
     *
     * @return string O caminho do arquivo.
     * @throws \App\Copia\CopiaInvalida Sem chave ou sem conseguir gravar.
     */
    public function gerar(DateTime $agora, string $tipo): string
    {
        $chave = $this->chave();
        $dados = json_encode($this->fotografar($agora), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $iv = random_bytes(self::TAMANHO_DO_IV);
        $selo = '';
        $cifrado = openssl_encrypt((string)gzencode($dados, 9), self::CIFRA, $chave, OPENSSL_RAW_DATA, $iv, $selo, self::MARCA, self::TAMANHO_DO_SELO);
        if ($cifrado === false) {
            throw new CopiaInvalida('Não foi possível criptografar a cópia.');
        }

        return $this->guardar(self::MARCA . $iv . $selo . $cifrado, $agora, $tipo);
    }

    /**
     * O banco inteiro como está agora, no formato que vai para o arquivo.
     *
     * @return array{criada_em: string, migracoes: list<string>, tabelas: array<string, array{colunas: list<string>, linhas: list<list<mixed>>}>}
     */
    public function fotografar(DateTime $agora): array
    {
        return [
            'criada_em' => $agora->format('Y-m-d H:i:s'),
            'migracoes' => $this->migracoes(),
            'tabelas' => $this->tabelas(),
        ];
    }

    /**
     * Guarda na pasta o conteúdo já criptografado. O arquivo só ganha o nome certo depois de
     * inteiro: uma cópia pela metade nunca aparece na lista.
     *
     * @throws \App\Copia\CopiaInvalida
     */
    public function guardar(string $conteudo, DateTime $quando, string $tipo): string
    {
        $pasta = $this->pasta();
        if (!is_dir($pasta) && !@mkdir($pasta, 0700, true) && !is_dir($pasta)) {
            throw new CopiaInvalida('Não foi possível criar a pasta das cópias.');
        }
        $caminho = $pasta . DS . 'copia-' . $quando->format('Y-m-d-His') . '-' . $tipo . '.copia';
        $parcial = $caminho . '.' . bin2hex(random_bytes(4)) . '.parcial';
        if (@file_put_contents($parcial, $conteudo, LOCK_EX) !== strlen($conteudo) || !@chmod($parcial, 0600) || !@rename($parcial, $caminho)) {
            @unlink($parcial);
            throw new CopiaInvalida('Não foi possível gravar a cópia. Confira o espaço e a permissão da pasta.');
        }

        return $caminho;
    }

    /**
     * Abre uma cópia.
     *
     * @return array{criada_em: string, migracoes: list<string>, tabelas: array<string, array{colunas: list<string>, linhas: list<list<mixed>>}>}
     * @throws \App\Copia\CopiaInvalida Arquivo que não é cópia, foi mexido ou é de outra chave.
     */
    public function abrir(string $conteudo): array
    {
        $inicio = strlen(self::MARCA);
        $corpo = $inicio + self::TAMANHO_DO_IV + self::TAMANHO_DO_SELO;
        if (!str_starts_with($conteudo, self::MARCA) || strlen($conteudo) <= $corpo) {
            throw new CopiaInvalida('Este arquivo não é uma cópia de segurança do sistema.');
        }
        $compactado = openssl_decrypt(
            substr($conteudo, $corpo),
            self::CIFRA,
            $this->chave(),
            OPENSSL_RAW_DATA,
            substr($conteudo, $inicio, self::TAMANHO_DO_IV),
            substr($conteudo, $inicio + self::TAMANHO_DO_IV, self::TAMANHO_DO_SELO),
            self::MARCA,
        );
        if ($compactado === false) {
            throw new CopiaInvalida('Não foi possível abrir a cópia: a chave é outra ou o arquivo está danificado.');
        }
        try {
            /** @var array{criada_em: string, migracoes: list<string>, tabelas: array<string, array{colunas: list<string>, linhas: list<list<mixed>>}>} $dados */
            $dados = json_decode((string)gzdecode($compactado), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new CopiaInvalida('A cópia abriu, mas o conteúdo está incompleto.');
        }

        return $dados;
    }

    /**
     * Abre uma cópia que está num arquivo.
     *
     * @return array{criada_em: string, migracoes: list<string>, tabelas: array<string, array{colunas: list<string>, linhas: list<list<mixed>>}>}
     * @throws \App\Copia\CopiaInvalida
     */
    public function ler(string $caminho): array
    {
        return $this->abrir(is_file($caminho) ? (string)file_get_contents($caminho) : '');
    }

    /**
     * As cópias guardadas, da mais nova para a mais antiga. Outros arquivos da pasta ficam de fora.
     *
     * @return list<array{nome: string, caminho: string, tipo: string, quando: \Cake\I18n\DateTime}>
     */
    public function listar(): array
    {
        $copias = [];
        foreach (glob($this->pasta() . DS . 'copia-*.copia') ?: [] as $caminho) {
            if (preg_match(self::NOME, basename($caminho), $partes) !== 1 || !in_array($partes[2], self::TIPOS, true)) {
                continue;
            }
            $quando = DateTime::createFromFormat('Y-m-d-His', $partes[1], 'America/Sao_Paulo');
            $copias[] = ['nome' => basename($caminho), 'caminho' => $caminho, 'tipo' => $partes[2], 'quando' => $quando];
        }
        usort($copias, fn(array $a, array $b): int => [$b['quando'], $b['nome']] <=> [$a['quando'], $a['nome']]);

        return $copias;
    }

    /**
     * Apaga as cópias que passaram da retenção: ficam as diárias dos 7 últimos dias, a última de
     * cada uma das 4 semanas antes deles e a última de cada um dos 12 meses antes delas. Contam
     * os dias com cópia, então uma pausa não apaga as que restam. As outras (baixada, antes de
     * restaurar e enviada) ficam 30 dias na pasta.
     */
    public function limpar(DateTime $agora): void
    {
        $contados = ['Y-m-d' => [], 'o-W' => [], 'Y-m' => []];
        foreach ($this->listar() as $copia) {
            if ($copia['tipo'] !== 'diaria') {
                if ((int)filemtime($copia['caminho']) < $agora->subDays(self::DIAS_DAS_OUTRAS)->getTimestamp()) {
                    unlink($copia['caminho']);
                }
                continue;
            }
            foreach (self::RETENCAO as $periodo => $quantos) {
                $chave = $copia['quando']->format($periodo);
                if (in_array($chave, $contados[$periodo], true)) {
                    // Da mesma semana ou do mesmo mês de uma mais nova: só a mais nova fica.
                    unlink($copia['caminho']);
                    continue 2;
                }
                if (count($contados[$periodo]) < $quantos) {
                    $contados[$periodo][] = $chave;
                    continue 2;
                }
            }
            unlink($copia['caminho']);
        }
    }

    /**
     * Guarda que a cópia diária falhou, para o aviso do Início.
     */
    public function registrarFalha(string $motivo, DateTime $quando): void
    {
        $pasta = $this->pasta();
        if (is_dir($pasta) || @mkdir($pasta, 0700, true)) {
            @file_put_contents($pasta . DS . self::FALHA, $quando->format('Y-m-d H:i:s') . "\n" . $motivo);
        }
    }

    /**
     * A cópia deu certo: o aviso sai.
     */
    public function esquecerFalha(): void
    {
        if (is_file($this->pasta() . DS . self::FALHA)) {
            unlink($this->pasta() . DS . self::FALHA);
        }
    }

    /**
     * O que há de errado com as cópias diárias, ou null. Em desenvolvimento não há agendador:
     * ali só avisa a falha.
     */
    public function problema(DateTime $agora): ?string
    {
        $falha = $this->pasta() . DS . self::FALHA;
        if (is_file($falha)) {
            [$quando, $motivo] = explode("\n", (string)file_get_contents($falha), 2) + ['', ''];
            $dia = Formatador::formatarData(new Date(substr($quando, 0, 10)));

            return trim("A cópia de $dia falhou. $motivo");
        }
        if (Configure::read('debug')) {
            return null;
        }
        $diarias = array_filter($this->listar(), fn(array $copia): bool => $copia['tipo'] === 'diaria');
        $ultima = $diarias === [] ? null : reset($diarias)['quando'];
        if ($ultima === null) {
            return 'Nenhuma cópia diária foi feita ainda.';
        }

        return $ultima->lessThan($agora->subHours(self::HORAS_SEM_COPIA))
            ? 'A última cópia diária foi em ' . Formatador::formatarData(new Date($ultima)) . '.'
            : null;
    }

    /**
     * As migrations aplicadas no banco: uma cópia só volta para um banco na mesma versão.
     *
     * @return list<string>
     */
    public function migracoes(): array
    {
        return array_map('strval', array_column(
            $this->conexao()->execute('SELECT version FROM cake_migrations ORDER BY version')->fetchAll('assoc'),
            'version',
        ));
    }

    /**
     * As tabelas do sistema, em ordem alfabética.
     *
     * @return list<string>
     */
    public function nomesDasTabelas(): array
    {
        $nomes = array_column($this->conexao()->execute(
            "SELECT table_name AS nome FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY table_name",
        )->fetchAll('assoc'), 'nome');

        return array_values(array_diff($nomes, self::CONTROLE));
    }

    /**
     * O banco do sistema (nos testes, o de teste).
     */
    public function conexao(): Connection
    {
        /** @var \Cake\Database\Connection $conexao */
        $conexao = ConnectionManager::get('default');

        return $conexao;
    }

    /**
     * A pasta das cópias, sem a barra do fim.
     */
    public function pasta(): string
    {
        return rtrim((string)Configure::read('Copia.pasta'), '/\\');
    }

    /**
     * Tudo numa transação: as tabelas saem do mesmo instante, mesmo com alguém lançando.
     *
     * @return array<string, array{colunas: list<string>, linhas: list<list<mixed>>}>
     */
    private function tabelas(): array
    {
        $conexao = $this->conexao();

        return $conexao->transactional(function () use ($conexao): array {
            $tabelas = [];
            foreach ($this->nomesDasTabelas() as $nome) {
                $linhas = $conexao->execute('SELECT * FROM ' . $conexao->getDriver()->quoteIdentifier($nome))->fetchAll('assoc');
                $tabelas[$nome] = [
                    'colunas' => array_keys($linhas[0] ?? []),
                    'linhas' => array_map(array_values(...), $linhas),
                ];
            }

            return $tabelas;
        });
    }

    /**
     * @throws \App\Copia\CopiaInvalida
     */
    private function chave(): string
    {
        if (!$this->configurada()) {
            throw new CopiaInvalida('Falta a chave da cópia: preencha COPIA_CHAVE no .env.');
        }

        return (string)hex2bin((string)Configure::read('Copia.chave'));
    }
}
