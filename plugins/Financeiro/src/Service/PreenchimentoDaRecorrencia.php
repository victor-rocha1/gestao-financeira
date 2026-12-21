<?php
declare(strict_types=1);

namespace Financeiro\Service;

use App\Apoio\Formatador;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Financeiro\Action\DefinirLimite;
use Financeiro\Enum\TipoConta;
use Financeiro\Enum\TipoRecorrencia;
use Financeiro\Form\GastoForm;

/**
 * O Lançar já preenchido por uma conta fixa ou assinatura do checklist (HU-31): o valor
 * previsto, a categoria, o nome na descrição e a conta ou o cartão de onde sai.
 */
final class PreenchimentoDaRecorrencia
{
    use LocatorAwareTrait;

    /**
     * @param \Cake\I18n\Date $hoje
     */
    public function __construct(private readonly Date $hoje)
    {
    }

    /**
     * Nulo para a fatura, a aplicação, a arquivada antes deste mês, a que não existe ou é de
     * outro perfil. Categoria ou conta arquivada fica de fora, para escolher outra.
     *
     * @return array{valor: string, categoria_id?: int, descricao: string, pagar_com: string, conta_id?: int, cartao_id?: int}|null
     */
    public function dados(mixed $id): ?array
    {
        if (!is_string($id) || !ctype_digit($id)) {
            return null;
        }
        /** @var \Financeiro\Model\Entity\Recorrencia|null $recorrencia */
        $recorrencia = $this->fetchTable('Financeiro.Recorrencias')->find()
            ->contain(['Categorias', 'Contas'])
            ->where([
                'Recorrencias.id' => (int)$id,
                'Recorrencias.tipo IN' => [TipoRecorrencia::ContaFixa->value, TipoRecorrencia::Assinatura->value],
                'OR' => ['Recorrencias.termina_em IS' => null, 'Recorrencias.termina_em >=' => DefinirLimite::primeiroMes($this->hoje)],
            ])
            ->first();
        if ($recorrencia === null) {
            return null;
        }
        $dados = [
            'valor' => Formatador::formatarCampo((int)$recorrencia->get('valor_centavos')),
            'descricao' => (string)$recorrencia->get('nome'),
            'pagar_com' => GastoForm::CONTA,
        ];
        $categoria = $recorrencia->get('categoria');
        if ($categoria !== null && $categoria->arquivada_em === null) {
            $dados['categoria_id'] = (int)$categoria->id;
        }
        $conta = $recorrencia->get('conta');
        if ($conta === null || $conta->arquivada_em !== null) {
            return $dados;
        }
        if ($conta->tipo !== TipoConta::Cartao->value) {
            return ['conta_id' => (int)$conta->id] + $dados;
        }
        $cartao = $this->fetchTable('Financeiro.Cartoes')->find()->where(['Cartoes.conta_id' => (int)$conta->id])->first();

        return $cartao === null ? $dados : ['pagar_com' => GastoForm::CARTAO, 'cartao_id' => (int)$cartao->id] + $dados;
    }
}
