<?php

namespace App\Services;

use App\Models\WhatsAppContact;

class SmsTemplateMessageBuilder
{
    public function __construct(
        private ContactAmountFormatter $amountFormatter,
        private TemplateParameterResolver $parameterResolver
    ) {}

    public function resolve(array $definition, WhatsAppContact $contact): string
    {
        $message = $this->parameterResolver->render(
            $definition['body'],
            $definition['parameter_format'] ?? 'none',
            $definition['parameters'] ?? [],
            $contact
        )['body'];

        if (! ($definition['append_financial_summary'] ?? false)) {
            return $message;
        }

        $labels = $definition['financial_labels'];
        $balance = $this->amountFormatter->format($contact->monto, true, 'saldo');
        $discount = $this->amountFormatter->formatDiscount($contact->descuento);
        $payment = $this->amountFormatter->format($contact->pago_unico, true, 'pago único');

        return $message."\n\n{$labels['balance']} $ {$balance}"
            ."\n{$labels['discount']} {$discount}"
            ."\n{$labels['payment']} $ {$payment}";
    }
}
