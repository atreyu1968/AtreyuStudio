"""Loopback HTTP test DOUBLE for OpenAI-compatible Ollama / LM Studio and embeddings.
It verifies transport, data isolation, scoring, and persistence; not model quality.
"""
import json,threading,subprocess,pathlib,tempfile,os
from http.server import BaseHTTPRequestHandler,ThreadingHTTPServer
root=pathlib.Path(__file__).resolve().parents[1]
fixture=json.loads((root/'creative/benchmark-fixture.json').read_text())
class Handler(BaseHTTPRequestHandler):
    def do_POST(self):
        val=json.loads(self.rfile.read(int(self.headers['Content-Length'])))
        if self.path=='/api/embed':
            vectors=[]
            for x in val['input']:
                # Test-only fixed vectors; no semantic model.
                seeds=['relicario','mensajero','puente','telegrama','mapa']
                vectors.append([int(s in x.lower()) for s in seeds]+[.01])
            result={'embeddings':vectors}
        elif self.path=='/v1/chat/completions':
            prompt=val['messages'][0]['content']
            assert 'PREGUNTAS' in prompt and 'DATOS' in prompt
            answers={}
            for q,f in zip(fixture['questions'],fixture['facts']):
                found=f['quote'] in prompt
                answers[q['id']]={'answer':q['answer'] if found else 'DESCONOCIDO','chapter':q['chapter'] if found else 0}
            result={'model':'transport-double','choices':[{'message':{'content':json.dumps(answers,ensure_ascii=False)},'finish_reason':'stop'}],'usage':{'prompt_tokens':123,'completion_tokens':42}}
        else:raise AssertionError(self.path)
        raw=json.dumps(result).encode();self.send_response(200);self.send_header('Content-type','application/json');self.send_header('Content-Length',str(len(raw)));self.end_headers();self.wfile.write(raw)
    def log_message(self,*a):pass
servers=[ThreadingHTTPServer(('127.0.0.1',p),Handler) for p in (11434,1234)]
for s in servers:threading.Thread(target=s.serve_forever,daemon=True).start()
try:
    with tempfile.TemporaryDirectory() as t:
        env=os.environ.copy();env['ATREYU_ENABLE_LOCAL_AI']='1'
        script='''define('STORAGE_DIR',$argv[1]);require $argv[2];mkdir(STORAGE_DIR.'/tmp',0700,true);
        foreach (['ollama','lmstudio'] as $provider) {
          $b=['provider'=>$provider,'model'=>'transport-double','authorize'=>true,'embedding_model'=>'double'];
          $recent=bench_local_run($b+['strategy'=>'recent']);$full=bench_local_run($b+['strategy'=>'full']);$semantic=bench_local_run($b+['strategy'=>'semantic']);
          if($recent['score']['correct']!==0||$full['score']['correct']!==5||$semantic['score']['correct']!==5)throw new RuntimeException('Unexpected test double scores.');
          echo "PASS loopback test double ".$provider." baseline, full, semantic, usage and exact grading\\n";
        }'''
        subprocess.run(['php','-r',script,t,str(root/'creative/Creative.php')],env=env,check=True)
finally:
    for s in servers:s.shutdown();s.server_close()
