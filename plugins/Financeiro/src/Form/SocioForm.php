<?php
declare(strict_types=1);

namespace Financeiro\Form;

use App\Apoio\Dinheiro;
use Cake\Form\Form;
use Cake\Form\Schema;
use Cake\I18n\Date;
use Cake\Validation\Validator;
use Financeiro\Enum\TipoConta;

/**
 * Retirada e aporte do sócio (HU-33 F3): o valor, a conta da empresa, a conta do perfil Pessoal,
 * a data e a descrição. A conta do Pessoal e o disponível quem confere é a MovimentarSocio, que
 * abre o outro perfil.
 */
class SocioForm extends Form
{
    use RegrasDoLancamentoTrait;

    public const CONTA_DO_PESSOAL = 'Escolha a conta do perfil Pessoal.';

    public function __construct(private readonly Date $hoje)
    {
        parent::__construct();
    }

    protected function _buildSchema(Schema $schema): Schema
    {
        foreach (['valor', 'descricao'] as $campo) {
            $schema->addField($campo, 'string');
        }
        foreach (['conta_id', 'pessoal_conta_id'] as $campo) {
            $schema->addField($campo, 'integer');
        }

        return $schema->addField('data', 'date');
    }

    public function validationDefault(Validator $validator): Validator
    {
        $this->regraDoValor($validator, 'valor', 'Informe um valor maior que zero.');
        $this->regraDaData($validator);
        $this->regraDaDescricao($validator);
        $this->regraDaConta($validator, 'conta_id', 'Escolha a conta da empresa.', TipoConta::comSaldo());

        return $validator
            ->requirePresence('pessoal_conta_id', true, self::CONTA_DO_PESSOAL)
            ->add('pessoal_conta_id', 'numero', [
                'rule' => fn($id): bool => is_numeric($id) && (int)$id > 0,
                'message' => self::CONTA_DO_PESSOAL,
            ]);
    }

    /**
     * Os dados limpos para a MovimentarSocio. Só depois de validar.
     *
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    public static function limpar(array $dados): array
    {
        $descricao = trim((string)($dados['descricao'] ?? ''));

        return [
            'valor_centavos' => (int)Dinheiro::deTexto((string)($dados['valor'] ?? '')),
            'data' => new Date((string)$dados['data']),
            'descricao' => $descricao === '' ? null : $descricao,
            'conta_id' => (int)$dados['conta_id'],
            'pessoal_conta_id' => (int)$dados['pessoal_conta_id'],
        ];
    }
}
