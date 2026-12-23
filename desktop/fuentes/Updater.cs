using System;
using System.IO;
using System.Net;
using System.Security.Cryptography;
using System.Text;
using System.Text.RegularExpressions;
using System.Collections.Generic;


static class Updater {
    public const string Repo="https://github.com/atreyu1968/AtreyuStudio";
    const string Api="https://api.github.com/repos/atreyu1968/AtreyuStudio/releases/latest";
    const string PreviewApi="https://api.github.com/repos/atreyu1968/AtreyuStudio/releases?per_page=50";
    public sealed class Release {public Version Version;public string Name,Url,Sha,Notes;public int Candidate;public string DisplayVersion{get{return Version.ToString(3)+(Candidate>0?" RC"+Candidate:"");}}}
    static HttpWebRequest Request(string address){
        ServicePointManager.SecurityProtocol=(SecurityProtocolType)3072;
        var r=(HttpWebRequest)WebRequest.Create(address);r.UserAgent="AtreyuStudio-Desktop/3.0";r.Timeout=15000;r.ReadWriteTimeout=30000;r.AllowAutoRedirect=true;
        return r;
    }
    static string ReadText(string url,int max){
        using(var response=Request(url).GetResponse())using(var stream=response.GetResponseStream())using(var memory=new MemoryStream()){
            var buffer=new byte[4096];int n;while((n=stream.Read(buffer,0,buffer.Length))>0){if(memory.Length+n>max)throw new IOException("Respuesta de actualización demasiado grande.");memory.Write(buffer,0,n);}
            return Encoding.UTF8.GetString(memory.ToArray());
        }
    }
    static string Get(Dictionary<string,object> d,string key){object v;return d.TryGetValue(key,out v)&&v!=null?Convert.ToString(v):"";}
    static Version BaseVersion(Version v){return new Version(v.Major,v.Minor,Math.Max(0,v.Build));}
    static Release Asset(Dictionary<string,object> d,Version version,int candidate,string tag){
        string name="Atreyu_EPUB_Studio_Setup_"+version.ToString(3)+(candidate>0?"_RC"+candidate:"")+"_Windows_x64.exe";
        string prefix=Repo+"/releases/download/"+tag+"/";
        object raw;object[] assets=d.TryGetValue("assets",out raw)?raw as object[]:null;
        if(assets==null)throw new IOException("La publicación no contiene archivos.");
        foreach(object asset in assets){
            var a=asset as Dictionary<string,object>;
            if(a==null||Get(a,"name")!=name)continue;
            string url=Get(a,"browser_download_url"),digest=Get(a,"digest");
            if(url!=prefix+name||!Regex.IsMatch(digest,@"^sha256:[a-fA-F0-9]{64}$"))throw new IOException("La publicación no tiene un instalador verificable mediante SHA-256.");
            string notes=Get(d,"body");if(notes.Length>800)notes=notes.Substring(0,800)+"…";
            return new Release{Version=version,Candidate=candidate,Name=name,Url=url,Sha=digest.Substring(7).ToLowerInvariant(),Notes=notes};
        }
        throw new IOException("La publicación no contiene el instalador Windows x64 esperado: "+name);
    }
    public static Release Parse(string json,Version current){
        var d=JsonReader.Parse(json) as Dictionary<string,object>;
        if(d==null)throw new IOException("Respuesta de versión estable no válida.");
        if(Get(d,"draft")=="True"||Get(d,"prerelease")=="True")return null;
        string tag=Get(d,"tag_name");
        if(!Regex.IsMatch(tag,@"^v?\d+\.\d+\.\d+$"))throw new IOException("La publicación no tiene una etiqueta de versión estable válida.");
        var version=Version.Parse(tag.TrimStart(new char[] { 'v' }));
        int cmp=BaseVersion(version).CompareTo(BaseVersion(current));
        // Assembly revision > 0 designates an installed RC; stable of same base supersedes it.
        if(cmp<0||(cmp==0&&current.Revision<=0))return null;
        return Asset(d,version,0,tag);
    }
    public static Release ParsePreview(string json,Version current){
        var rows=JsonReader.Parse(json) as object[];
        if(rows==null)throw new IOException("Lista de versiones candidatas no válida.");
        Dictionary<string,object> chosen=null;Version best=null;int bestRC=0;string bestTag="";
        foreach(object item in rows){
            var d=item as Dictionary<string,object>;if(d==null||Get(d,"draft")=="True"||Get(d,"prerelease")!="True")continue;
            string tag=Get(d,"tag_name");var m=Regex.Match(tag,@"^v?(\d+\.\d+\.\d+)-rc([1-9]\d{0,3})$");
            if(!m.Success)continue;Version v;if(!Version.TryParse(m.Groups[1].Value,out v))continue;int rc=int.Parse(m.Groups[2].Value);
            int cmp=BaseVersion(v).CompareTo(BaseVersion(current));
            if(cmp<0||(cmp==0&&(current.Revision<=0||rc<=current.Revision)))continue;
            if(best==null||v>best||(v==best&&rc>bestRC)){chosen=d;best=v;bestRC=rc;bestTag=tag;}
        }
        return chosen==null?null:Asset(chosen,best,bestRC,bestTag);
    }
    public static Release Check(Version current){
        try{return Parse(ReadText(Api,2097152),current);}
        catch(WebException e){var r=e.Response as HttpWebResponse;if(r!=null&&r.StatusCode==HttpStatusCode.NotFound){r.Close();return null;}throw;}
    }
    public static Release CheckPreview(Version current){return ParsePreview(ReadText(PreviewApi,4194304),current);}
    public static Release CheckAvailable(Version current,bool includeCandidates){
        Release stable=Check(current);
        if(!includeCandidates)return stable;
        Release preview=CheckPreview(current);
        return preview!=null&&(stable==null||BaseVersion(preview.Version)>BaseVersion(stable.Version))?preview:stable;
    }
    public static string Download(Release release){
        string folder=Path.Combine(LibraryLocation.Profile,"updates");Directory.CreateDirectory(folder);
        string dest=Path.Combine(folder,release.Name),tmp=dest+"."+Guid.NewGuid().ToString("N")+".download";
        try{
            using(var response=Request(release.Url).GetResponse())using(var input=response.GetResponseStream())using(var output=new FileStream(tmp,FileMode.CreateNew,FileAccess.Write,FileShare.None)){
                var buffer=new byte[65536];int n;long size=0;while((n=input.Read(buffer,0,buffer.Length))>0){size+=n;if(size>262144000)throw new IOException("El instalador supera el tamaño permitido.");output.Write(buffer,0,n);}
            }
            string hash;using(var h=SHA256.Create())using(var file=File.OpenRead(tmp))hash=BitConverter.ToString(h.ComputeHash(file)).Replace("-","").ToLowerInvariant();
            if(hash!=release.Sha)throw new IOException("La integridad SHA-256 no coincide. No se ejecutará el instalador.");
            if(File.Exists(dest))File.Delete(dest);File.Move(tmp,dest);return dest;
        }finally{if(File.Exists(tmp))File.Delete(tmp);}
    }
}
