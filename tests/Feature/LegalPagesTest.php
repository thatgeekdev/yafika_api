<?php

it('as páginas legais são públicas e mostram o conteúdo certo', function (string $url, string $text) {
    $this->get($url)->assertOk()->assertSee($text);
})->with([
    ['/privacidade', 'Política de privacidade'],
    ['/termos', 'Termos e condições'],
    ['/eliminar-conta', 'Eliminar conta e dados'],
]);

it('mostra o contacto de suporte só quando está definido', function () {
    config(['app.support_email' => null, 'app.support_phone' => null]);
    $this->get('/privacidade')->assertDontSee('mailto:')->assertSee('opção de ajuda dentro da aplicação');

    config(['app.support_email' => 'suporte@exemplo.test']);
    $this->get('/privacidade')->assertSee('mailto:suporte@exemplo.test', false);
});

it('as páginas ligam-se entre si', function () {
    $this->get('/termos')->assertSee(route('legal.privacy'), false)->assertSee(route('legal.delete-account'), false);
});

it('descreve o que a app recolhe, incluindo a localização do entregador', function () {
    $this->get('/privacidade')
        ->assertSee('Localização do telemóvel')
        ->assertSee('documento de identificação');
});
