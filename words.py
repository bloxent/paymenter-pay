# words.py: what customers read, in seven languages
import os
L = ('en', 'ar', 'de', 'fr', 'es', 'ru', 'zh')
W = {
'bill': ['Bill :number', 'الفاتورة :number', 'Rechnung :number', 'Facture :number', 'Factura :number', 'Счёт :number', '账单 :number'],
'silent': ['The provider does not take the payment right now. Please choose another way, or try again later.', 'لا يقبل مزوّد الدفع العملية الآن. اختر طريقة أخرى أو حاول لاحقًا.', 'Der Anbieter nimmt die Zahlung gerade nicht an. Bitte wähle einen anderen Weg oder versuche es später noch einmal.', "Le prestataire n'accepte pas le paiement pour le moment. Choisissez un autre moyen ou réessayez plus tard.", 'El proveedor no acepta el pago en este momento. Elige otra forma o inténtalo más tarde.', 'Платёжный сервис сейчас не принимает платёж. Выберите другой способ или попробуйте позже.', '支付服务商暂时无法受理。请选择其他方式，或稍后再试。'],
'pay': ['Pay', 'ادفع', 'Bezahlen', 'Payer', 'Pagar', 'Оплатить', '付款'],
'opens': ['The payment opens in a moment.', 'ستُفتح صفحة الدفع بعد لحظات.', 'Die Zahlung öffnet sich gleich.', "Le paiement s'ouvre dans un instant.", 'El pago se abrirá en un momento.', 'Окно оплаты сейчас откроется.', '付款窗口即将打开。'],
'blocked': ['The payment page could not be loaded. Allow paddle.com in your browser and open this page again.', 'تعذّر تحميل صفحة الدفع. اسمح لموقع paddle.com في متصفحك ثم افتح هذه الصفحة من جديد.', 'Die Zahlungsseite konnte nicht geladen werden. Erlaube paddle.com in deinem Browser und öffne diese Seite neu.', "La page de paiement n'a pas pu être chargée. Autorisez paddle.com dans votre navigateur et rouvrez cette page.", 'No se pudo cargar la página de pago. Permite paddle.com en tu navegador y vuelve a abrir esta página.', 'Не удалось загрузить страницу оплаты. Разрешите paddle.com в браузере и откройте страницу снова.', '付款页面无法加载。请在浏览器中允许 paddle.com，然后重新打开本页。'],
'to_bill': ['To the bill', 'إلى الفاتورة', 'Zur Rechnung', 'Voir la facture', 'Ver la factura', 'К счёту', '查看账单'],
}
here = os.path.dirname(os.path.abspath(__file__)); say = lambda s: "'" + s.replace('\\', '\\\\').replace("'", "\\'") + "'"
for k, v in W.items(): assert len(v) == 7, k
for i, l in enumerate(L):
    os.makedirs(f'{here}/BloxentPay/lang/{l}', exist_ok=True)
    open(f'{here}/BloxentPay/lang/{l}/t.php', 'w', encoding='utf8', newline='\n').write('<?php\n\nreturn [\n' + ''.join(f'    {say(k)} => {say(v[i])},\n' for k, v in W.items()) + '];\n')
print(len(W), 'words')
