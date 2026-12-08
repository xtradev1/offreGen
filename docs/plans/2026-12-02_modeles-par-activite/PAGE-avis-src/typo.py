import io,re,sys
s=io.open('source.html',encoding='utf-8').read()
NB=chr(160)
out=[];skip=False
for part in re.split(r'(<style[^>]*>.*?</style>)',s,flags=re.S):
    if part.startswith('<style'): out.append(part); continue
    part=part.replace(chr(171)+' ',chr(171)+NB).replace(' '+chr(187),NB+chr(187))
    part=re.sub(r' ([:;!?])(?=[\s<\'"`,)]|$)',lambda m:NB+m.group(1),part)
    out.append(part)
r=''.join(out)
assert not any(c in r for c in (chr(0x2013),chr(0x2014))) and '&'+'mdash;' not in r
io.open('out/index.html','w',encoding='utf-8',newline='\n').write(r)
print('nbsp',r.count(NB))
