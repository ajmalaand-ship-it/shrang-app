<?php

return [
    'package_price' => ':credits créditos · :price',
    'topics' => [
        'getting-started' => ['title' => 'Primeiros passos', 'summary' => 'Crie sua conta e sua primeira música.'],
        'creating-songs' => ['title' => 'Criação de músicas', 'summary' => 'Letras, estilos musicais, vozes e duração.'],
        'languages-and-pronunciation' => ['title' => 'Idiomas e pronúncia', 'summary' => 'Idiomas disponíveis e dicas para que a letra fique mais clara.'],
        'credits-and-payments' => ['title' => 'Créditos e pagamentos', 'summary' => 'Preços, compra de créditos e reembolsos.'],
        'files-covers-and-reels' => ['title' => 'Arquivos, capas e reels', 'summary' => 'Downloads, capas, reels e por quanto tempo os arquivos ficam disponíveis.'],
        'account-and-privacy' => ['title' => 'Conta e privacidade', 'summary' => 'Entrada, músicas privadas, compartilhamento e exclusão da conta.'],
        'fixing-problems' => ['title' => 'Solução de problemas', 'summary' => 'O que as mensagens de erro significam e o que você pode fazer.'],
    ],
    'articles' => [
        'what-is-shrang' => ['title' => 'O que é o Shrang?', 'body' => <<<'TEXT'
O Shrang transforma suas palavras em músicas. Escolha primeiro o idioma. Use seu poema ou deixe o Shrang escrever a letra com base na sua ideia. Você também pode criar música sem voz.
TEXT],
        'create-your-first-song' => ['title' => 'Crie sua primeira música', 'body' => <<<'TEXT'
1. Abra **Criar música**. O idioma da música deve ser o mesmo do poema.
2. Escolha **Escreva a letra para mim**, **Já tenho a letra** ou **Música de fundo**. A música de fundo não tem voz.
3. Escreva uma ideia curta ou cole o poema. Se aparecer uma sugestão após tocar em **Continuar**, mude de opção sem perder o texto ou escolha **Não, continuar assim**.
4. Escolha o estilo e a voz e depois a duração.
5. Escolha **Pública** ou **Privada**. Músicas públicas podem aparecer nas buscas. Só você pode ouvir as privadas.
6. Confira as opções e toque em **Criar música**.
TEXT],
        'free-credits' => ['title' => 'Créditos grátis ao criar uma conta', 'body' => <<<'TEXT'
Sua primeira música completa é grátis. Contas novas que atendam aos requisitos podem receber {{signup_bonus}} créditos grátis. Se o Shrang pedir para confirmar seu e-mail, faça isso primeiro. Cada pessoa pode receber os créditos grátis uma única vez. Um e-mail que já os recebeu ou uma rede que já atingiu o limite de créditos grátis pode não ter direito a recebê-los. Não crie contas extras para conseguir mais créditos. Créditos grátis não têm valor em dinheiro.
TEXT],
        'writing-lyrics' => ['title' => 'Como escrever uma letra fácil de cantar', 'body' => <<<'TEXT'
- Escreva uma letra curta. Músicas curtas costumam soar mais claras. Veja a recomendação de palavras abaixo do campo da letra.
- Escreva cada verso em uma linha e deixe uma linha vazia entre as estrofes. Essas pausas dão espaço para respirar durante o canto.
- Use a ortografia habitual. Enfeites de alongamento e símbolos decorativos são removidos automaticamente.
- Use palavras que você escreveu ou tem permissão para usar.
TEXT],
        'write-for-me' => ['title' => 'Deixe o Shrang escrever a letra', 'body' => <<<'TEXT'
Escolha o idioma e depois **Escreva a letra para mim**. Diga para quem é a música e o que quer dizer. Toque em **Continuar**. Você pode editar a letra antes de criar a música.
TEXT],
        'paste-your-poem' => ['title' => 'Digite ou cole seu poema ou a letra da música', 'body' => 'Escolha **Já tenho a letra**. Digite ou cole apenas as palavras que serão cantadas, um verso por linha. Use a escrita do idioma. Para o pashto, por exemplo, use o alfabeto pashto em vez do latino. Confira a ortografia e retire notas e instruções.'],
        'birthday-song' => ['title' => 'Crie uma música de aniversário', 'body' => 'Escolha **Escreva a letra para mim**. Informe a ocasião, o nome e a relação com você, por exemplo, “uma música de aniversário para minha irmã Sara”. Para um casamento ou outra festa, mude a ocasião. Mantenha a sugestão se estiver correta. Confira a letra e o nome.'],
        'style-and-voice' => ['title' => 'Como escolher um estilo e uma voz', 'body' => <<<'TEXT'
Cada idioma tem seus estilos. Por exemplo, ghazal ou attan para pachto, e pop ou música lenta para inglês. **Deixe o Shrang escolher** seleciona a opção que mais combina com sua letra. Você também pode descrever o som, por exemplo: “rubab suave, ritmo lento e emocionante”.

Vozes disponíveis: deixe o Shrang escolher, voz masculina, voz feminina, dueto ou coral.
TEXT],
        'song-lengths' => ['title' => 'Duração das músicas: 30 segundos, 60 segundos ou 3 minutos', 'body' => <<<'TEXT'
- 30 segundos: curta e clara, boa para redes sociais. Cabem cerca de {{words_30}} palavras.
- 60 segundos: uma música curta e completa. Cabem cerca de {{words_60}} palavras.
- 3 minutos: uma música completa com estrofes e refrão. Cabem cerca de {{words_180}} palavras.

Se a letra for longa para a duração escolhida, o Shrang mostra um aviso. Você ainda pode criar a música, mas algumas palavras podem ser cantadas depressa ou ficar de fora.
TEXT],
        'background-music' => ['title' => 'Música de fundo', 'body' => <<<'TEXT'
Escolha **Música de fundo** no menu ou na página de criação. Selecione a finalidade e o clima, descreva o som e crie a faixa. Ela não tem voz e custa {{bed_music}} créditos.
TEXT],
        'song-languages' => ['title' => 'Em quais idiomas posso criar músicas?', 'body' => <<<'TEXT'
Escolha o idioma do poema. Se começar com uma ideia, escolha o idioma em que o Shrang deve escrever e cantar. Você pode alterá-lo acima da caixa de texto sem perder o que escreveu.
TEXT],
        'pronunciation-tips' => ['title' => 'Por que algumas palavras saem com a pronúncia errada?', 'body' => <<<'TEXT'
A voz que canta é criada por IA. Às vezes ela lê uma palavra de forma incorreta. Algumas dicas:

- Escolha uma duração menor.
- Use a ortografia habitual.
- Escreva versos curtos e deixe uma linha vazia entre as estrofes.
- Tente de novo. Cada música sai de um jeito.

Melhoramos a pronúncia continuamente, palavra por palavra.
TEXT],
        'credit-costs' => ['title' => 'Quantos créditos custa cada opção?', 'body' => <<<'TEXT'
- Música de 30 segundos: {{song_30}} créditos
- Música de 60 segundos: {{song_60}} créditos
- Música de 3 minutos: {{song_180}} créditos
- Toda música inclui uma capa.
- Música de fundo: {{bed_music}} créditos
- Nova capa para uma música: {{new_cover}} créditos
- Reel: {{reel_price}}, até {{reels_per_day}} reels por dia
- **Escreva a letra para mim**: grátis

O Shrang mostra o preço antes de você confirmar.
TEXT],
        'buying-credits' => ['title' => 'Como comprar créditos', 'body' => <<<'TEXT'
Abra **Créditos** no menu e escolha um pacote:

{{packages}}

A Stripe processa o pagamento com segurança. Nunca vemos os dados do seu cartão. Os créditos entram logo após o pagamento e não expiram enquanto sua conta estiver ativa. Sem assinatura. Se você comprou créditos, guardamos suas músicas até você excluí-las.
TEXT],
        'song-failed-credits' => ['title' => 'Minha música falhou. Perdi meus créditos?', 'body' => <<<'TEXT'
Não. Se uma música, capa ou reel falhar, os créditos voltam automaticamente para sua conta. Você não precisa falar com a gente.

1. Abra a música e leia a mensagem abaixo dela.
2. Clique em **Tente de novo**. A maioria dos problemas é temporária.
3. Se falhar de novo, use o link **Como resolver** na mensagem.
TEXT],
        'finished-song-refunds' => ['title' => 'Por que não há reembolso de créditos para uma música pronta?', 'body' => <<<'TEXT'
Cada música é criada por IA e cada resultado é diferente. Quando a música fica pronta, o trabalho foi concluído e os créditos são usados, mesmo que você não goste da pronúncia, da música ou da voz. Experimente uma duração menor, outro estilo ou outra voz, ou crie a música de novo.

Se você receber uma cobrança indevida, escreva para support@shrang.com em até 14 dias.
TEXT],
        'downloading-your-song' => ['title' => 'Como baixar sua música', 'body' => ''],
        'file-retention' => ['title' => 'Por quanto tempo meus arquivos ficam disponíveis?', 'body' => 'As músicas públicas ficam no Shrang até você excluí-las ou torná-las privadas. Músicas privadas — Se você comprou créditos, guardamos suas músicas até você excluí-las. Nas contas gratuitas, excluímos os arquivos da música, a capa e o reel 90 dias após a criação da música ou a mudança para privada, o que ocorrer por último. O título e a letra ficam na sua conta.'],
        'cover-art' => ['title' => 'Capa da música', 'body' => <<<'TEXT'
A música inclui uma capa. Se não for possível criar a capa inclusa, a música continua disponível. Abra a música no **Estúdio** e escolha **Nova capa** para tentar criar a capa inclusa de novo, sem custo. Se já houver uma capa e você quiser outra, **Nova capa** custa {{new_cover}} créditos. Escolha **Usar a nova capa** ou **Manter a capa anterior**.
TEXT],
        'making-a-reel' => ['title' => 'Como criar um reel', 'body' => ''],
        'signing-in' => ['title' => 'Entrada e senhas', 'body' => <<<'TEXT'
Você pode entrar com e-mail e senha ou com Google. Esqueceu a senha? Na página de entrada, clique em **Esqueceu a senha?** e siga as instruções no e-mail. Se não encontrar nosso e-mail, procure na pasta de spam.
TEXT],
        'song-privacy' => ['title' => 'Quem pode ver minhas músicas?', 'body' => ''],
        'deleting-your-account' => ['title' => 'Como excluir sua conta', 'body' => <<<'TEXT'
Se você comprou créditos, guardamos suas músicas até você excluí-las. Ao excluir a conta, os arquivos são apagados mesmo antes dos 90 dias.

Abra **Conta** e escolha **Excluir minha conta**. Siga as etapas de verificação que aparecerem e confirme. Sua conta e seus arquivos serão excluídos. Baixe antes o que quiser guardar. Não é possível desfazer a exclusão.

Podemos manter registros básicos, como os de pagamento, quando a lei exigir. Também guardamos registros codificados para evitar pedidos repetidos de créditos grátis. Consulte a [Política de privacidade](/privacy) para saber mais.
TEXT],
        'your-data-and-privacy' => ['title' => 'Seus dados e sua privacidade', 'body' => <<<'TEXT'
Não vendemos seus dados. Para pedir uma cópia, corrigir ou excluir os dados, escreva para support@shrang.com. Leia a [Política de privacidade](/privacy) completa para saber mais. Você escolhe quem pode ouvir.
TEXT],
        'song-taking-a-long-time' => ['title' => 'A música está demorando', 'body' => <<<'TEXT'
Músicas costumam levar de 1 a 2 minutos, capas de 20 a 40 segundos e reels de 30 a 60 segundos. Se o serviço de música estiver ocupado, pode demorar mais. Você pode sair da página. O Shrang continua trabalhando e a música aparecerá em **Meus clipes**. Os créditos só são usados quando a música fica pronta.
TEXT],
        'lyrics-not-accepted' => ['title' => 'Sua letra não foi aceita', 'body' => <<<'TEXT'
Às vezes a IA musical rejeita letras parecidas com músicas existentes ou que tenham palavras não permitidas. Seus créditos são devolvidos. Tente mudar algumas linhas, remover nomes de artistas reais ou de músicas e criar de novo.

Músicas de 30 segundos funcionam melhor com letras curtas. Para uma letra mais longa, escolha 60 segundos.
TEXT],
        'error-message' => ['title' => 'Estou vendo uma mensagem de erro', 'body' => ''],
    ],
];
