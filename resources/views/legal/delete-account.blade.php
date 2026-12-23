@extends('legal.layout')
@section('title', 'Eliminar conta e dados')
@section('content')
<p>Pode pedir a eliminação da sua conta Yafika (cliente ou entregador) e dos dados pessoais associados.</p>

<h2>Como pedir</h2>
<ol>
    <li>Envie-nos o pedido a partir do e-mail ou do telefone com que criou a conta, indicando <em>"Eliminar a minha conta"</em> e o <strong>número de telefone</strong> da conta.</li>
    <li>Confirmamos que é mesmo o titular da conta.</li>
    <li>Eliminamos a conta e os dados pessoais, e confirmamos por mensagem quando estiver feito.</li>
</ol>
@include('legal._contact')

<h2>O que é eliminado</h2>
<ul>
    <li>Nome, telefone, e-mail e palavra-passe.</li>
    <li>Moradas guardadas.</li>
    <li>Fotografia, documento e matrícula (entregadores).</li>
    <li>A sessão iniciada nos seus telemóveis.</li>
</ul>

<h2>O que pode ficar</h2>
<p>Os registos financeiros (pedidos pagos, reembolsos, liquidações e valores por entregar) têm de ser conservados por razões legais e de contabilidade. Ficam sem os seus dados de identificação sempre que a lei o permitir.</p>

<h2>Antes de pedir</h2>
<p>Se tiver um pedido em curso, ou dinheiro por entregar à Yafika (entregadores), o pedido só pode ser concluído depois de isso ficar resolvido.</p>
@endsection
