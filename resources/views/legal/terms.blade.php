@extends('legal.layout')
@section('title', 'Termos e condições')
@section('content')
<p>Estes termos regulam o uso das aplicações <strong>Yafika</strong> e <strong>Yafika Entregador</strong>, operadas por {{ config('app.company_name') }}. Ao criar uma conta ou fazer um pedido, aceita estes termos e a nossa <a href="{{ route('legal.privacy') }}">política de privacidade</a>.</p>

<h2>1. O que é a Yafika</h2>
<p>A Yafika é uma plataforma que liga clientes a lojas e a entregadores na Beira. As lojas preparam os produtos e os entregadores levam-nos até si. A Yafika gere a plataforma, os pedidos, os pagamentos e o apoio.</p>

<h2>2. A sua conta</h2>
<ul>
    <li>Tem de ter 18 anos ou mais e indicar dados verdadeiros.</li>
    <li>A conta é pessoal. Guarde a sua palavra-passe e não partilhe os códigos que recebe por SMS.</li>
    <li>Pode ter apenas uma conta com o mesmo número de telefone.</li>
</ul>

<h2>3. Pedidos, preços e entrega</h2>
<ul>
    <li>Os preços dos produtos são definidos por cada loja. O valor final (produtos, entrega e total) é calculado pela Yafika e mostrado antes de confirmar o pedido.</li>
    <li>A loja pode aceitar ou rejeitar o pedido e pode estar fechada ou ter os pedidos pausados.</li>
    <li>Os tempos indicados são estimativas e podem variar.</li>
    <li>Na entrega, pode ser pedido um código de confirmação. Só o deve dar ao entregador quando receber o pedido.</li>
</ul>

<h2>4. Pagamento</h2>
<p>O pagamento pode ser feito em numerário na entrega ou pelos meios electrónicos que a aplicação indicar. Em numerário, deve ter o valor certo disponível. Se um pagamento electrónico falhar, o pedido não segue até estar pago.</p>

<h2>5. Cancelamentos e reembolsos</h2>
<p>As condições para cancelar um pedido e para receber um reembolso dependem do estado do pedido e são mostradas na aplicação. Se houver um problema com o seu pedido, use a opção de ajuda e a nossa equipa analisa o caso.</p>

<h2>6. Uso adequado</h2>
<p>Não pode usar a Yafika para fraude, abuso de entregadores ou lojas, falsificação de dados, ou qualquer fim ilegal. Podemos suspender ou encerrar contas que o façam.</p>

<h2>7. Entregadores</h2>
<ul>
    <li>Para entregar, o entregador candidata-se com a fotografia, o documento e os dados do veículo, e só começa depois de aprovado.</li>
    <li>Deve aceitar apenas entregas que consiga cumprir, tratar os pedidos com cuidado e usar a localização apenas para a entrega.</li>
    <li>O numerário cobrado em nome da Yafika deve ser entregue à Yafika nos termos combinados. A aplicação pode impedir novas entregas em numerário se esse valor passar o limite definido.</li>
    <li>Os ganhos por entrega são mostrados antes de aceitar a oferta.</li>
</ul>

<h2>8. Lojas</h2>
<p>As lojas são responsáveis pelos produtos que vendem, pelos preços, pela qualidade e pelo cumprimento da lei aplicável (incluindo a higiene dos alimentos).</p>

<h2>9. Responsabilidade</h2>
<p>Fazemos o possível para que a plataforma funcione sem falhas, mas não garantimos que esteja sempre disponível. A Yafika não responde por atrasos ou falhas causados por motivos fora do seu controlo, nem pela qualidade dos produtos preparados pelas lojas, sem prejuízo dos direitos que a lei lhe reconhece como consumidor.</p>

<h2>10. Alterações</h2>
<p>Podemos alterar estes termos. A versão em vigor é sempre a desta página e, se a alteração for importante, avisamos na aplicação.</p>

<h2>11. Lei aplicável e contacto</h2>
<p>Estes termos regem-se pelas leis de Moçambique.</p>
@include('legal._contact')
@endsection
