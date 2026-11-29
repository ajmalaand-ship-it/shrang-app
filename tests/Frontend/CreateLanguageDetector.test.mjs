import assert from 'node:assert/strict';
import {detectLyricsLanguage, isMismatch} from '../../resources/js/create-language-detector.js';
const config={minimumLetters:3,dominance:.7,hints:{ps:'ټډړږښګځڅڼۍې',ur:'ٹڈڑںےھ',ar:'ةى',fa:'پچژگ'},labels:{en:'English',hi:'Hindi',ps:'Pashto',ur:'Urdu',ar:'Arabic',fa:'Dari/Farsi'},persianFamily:['fa','fa_af','fa_ir']};
for(const [value,expected] of [['Love is here tonight','en'],['मेरा दिल गाता है','hi'],['زما زړه ټپه وایي','ps'],['میرا دل ٹوٹ گیا ہے','ur'],['هذه أغنية جميلة','ar'],['دل من پر از عشق است','fa']]) assert.equal(detectLyricsLanguage(value,config)?.language,expected);
assert.equal(detectLyricsLanguage('من تو دل عشق',config),null);
assert.equal(isMismatch(detectLyricsLanguage('دل من پر از عشق است',config),'fa_af',config),false);
assert.equal(isMismatch(detectLyricsLanguage('میرا دل ٹوٹ گیا ہے',config),'ps',config),true);
