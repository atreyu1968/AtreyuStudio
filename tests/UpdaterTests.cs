using System;
using System.Diagnostics;
using System.IO;
static class UpdaterTests {
    static string Release(string tag,bool preview,string name,string digest){
        return "{\"tag_name\":\""+tag+"\",\"draft\":false,\"prerelease\":"+(preview?"true":"false")+",\"body\":\"Notas\",\"assets\":[{\"name\":\""+name+"\",\"browser_download_url\":\""+Updater.Repo+"/releases/download/"+tag+"/"+name+"\",\"digest\":\""+digest+"\"}]}";
    }
    static void Check(bool cond,string label){if(!cond)throw new Exception(label);Console.WriteLine("PASS "+label);}
    static int Main(string[] args){
        try{
            if(args.Length==1&&args[0]=="--live"){
                var r=LegacyUpdater22.Check(new Version(2,2,2,0));
                Check(r!=null&&r.Version==new Version(2,2,3),"legacy updater finds stable bridge over actual GitHub API");
                string bridge=LegacyUpdater22.Download(r);Check(File.Exists(bridge),"legacy updater actually downloads and verifies bridge");
                using(var p=Process.Start(bridge,"--probe")){p.WaitForExit();Check(p.ExitCode==0,"actual bridge downloads and verifies candidate without installing");}
                return 0;
            }
            string hash="sha256:"+new string('a',64);
            string stable=Release("v2.2.3",false,"Atreyu_EPUB_Studio_Setup_2.2.3_Windows_x64.exe",hash);
            string rc4=Release("v3.0.0-rc4",true,"Atreyu_EPUB_Studio_Setup_3.0.0_RC4_Windows_x64.exe",hash);
            string rc5=Release("v3.0.0-rc5",true,"Atreyu_EPUB_Studio_Setup_3.0.0_RC5_Windows_x64.exe",hash);
            string rc6=Release("v3.0.0-rc6",true,"Atreyu_EPUB_Studio_Setup_3.0.0_RC6_Windows_x64.exe",hash);
            string final=Release("v3.0.0",false,"Atreyu_EPUB_Studio_Setup_3.0.0_Windows_x64.exe",hash);
            var old=LegacyUpdater22.Parse(stable,new Version(2,2,2,0));
            Check(old!=null&&old.Name=="Atreyu_EPUB_Studio_Setup_2.2.3_Windows_x64.exe","original 2.2 parser accepts bridge");
            Check(LegacyUpdater22.Parse(rc4,new Version(2,2,2,0))==null,"legacy does not mistake RC for stable");
            Check(Updater.ParsePreview("["+rc4+","+rc5+"]",new Version(2,2,2,0)).Candidate==5,"preview selects newest candidate");
            Check(Updater.ParsePreview("["+rc4+","+rc5+"]",new Version(3,0,0,4)).Candidate==5,"installed RC4 sees RC5");
            Check(Updater.ParsePreview("["+rc5+","+rc6+"]",new Version(3,0,0,5)).Candidate==6,"installed RC5 sees RC6");
            Check(Updater.ParsePreview("["+rc4+"]",new Version(3,0,0,4))==null,"no RC self-update");
            Check(Updater.ParsePreview("["+rc5+"]",new Version(3,0,0,0))==null,"stable 3.0 does not downgrade to RC");
            Check(Updater.Parse(final,new Version(3,0,0,4))!=null,"stable 3.0 supersedes RC4");
            Check(Updater.Parse(stable,new Version(3,0,0,4))==null,"no downgrade to bridge");
            try{Updater.ParsePreview("["+rc4.Replace(hash,"sha256:bad")+"]",new Version(2,2,2,0));throw new Exception("accepted invalid digest");}catch(IOException){Console.WriteLine("PASS invalid digest rejected");}
            try{Updater.ParsePreview("["+rc4.Replace(Updater.Repo,"https://evil.invalid")+"]",new Version(2,2,2,0));throw new Exception("accepted invalid URL");}catch(IOException){Console.WriteLine("PASS invalid asset URL rejected");}
            return 0;
        }catch(Exception e){Console.Error.WriteLine(e);return 1;}
    }
}
